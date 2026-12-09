<?php

namespace App\Services;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use App\Enums\ProposalDecision;
use App\Enums\ProposalStatus;
use App\Enums\ReceiptStatus;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Enrollment;
use App\Models\EnrollmentProposal;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Transición de un año al siguiente: prepara propuestas de matrícula a partir
 * de los resultados, las revisa y las confirma. Nunca crea cargos ni toca
 * cargos, pagos, recibos o tarifas.
 */
class EnrollmentTransition
{
    public const ALREADY_ENROLLED_NOTE = 'ya estaba matriculado';

    public const PAGE_SIZE = 300;

    private const CONFIRM_ATTEMPTS = 3;

    public function __construct(private readonly CareerGradeRules $careerRules) {}

    /**
     * Años posteriores al de origen, del más cercano al más lejano.
     *
     * @return EloquentCollection<int, AcademicYear>
     */
    public function targetYears(AcademicYear $source): EloquentCollection
    {
        return AcademicYear::query()->where('year', '>', $source->year)->orderBy('year')->get();
    }

    /**
     * Cuántas propuestas se crearían, sin escribir nada.
     *
     * @return array{created: int, existing: int, graduated: int, withdrawn: int, pending: int, without_rule: int, already_enrolled: int}
     */
    public function preview(AcademicYear $source, AcademicYear $target): array
    {
        return $this->plan($source, $target)['counts'];
    }

    /**
     * Crea las propuestas que faltan hacia el año destino. Solo agrega: nunca
     * modifica una propuesta existente, de modo que repetirlo no duplica ni
     * pisa las corregidas.
     *
     * @return array{created: int, existing: int, graduated: int, withdrawn: int, pending: int, without_rule: int, already_enrolled: int}
     *
     * @throws ValidationException Si el destino no es un año posterior al de origen.
     */
    public function prepare(AcademicYear $source, AcademicYear $target, User $user): array
    {
        $this->assertLaterYear($source, $target);

        return DB::transaction(function () use ($source, $target, $user): array {
            AcademicYear::query()->lockForUpdate()->findOrFail($source->getKey());

            ['counts' => $counts, 'rows' => $rows] = $this->plan($source, $target);
            $now = now();
            $inserted = 0;

            foreach (array_chunk($rows, 200) as $chunk) {
                $inserted += DB::table('enrollment_proposals')->upsert(array_map(fn (array $row): array => $row + [
                    'target_academic_year_id' => $target->getKey(),
                    'decision' => ProposalDecision::Enroll->value,
                    'status' => ProposalStatus::Proposed->value,
                    'created_by' => $user->getKey(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk), ['source_enrollment_id'], ['source_enrollment_id']);
            }

            $counts['existing'] += $counts['created'] - $inserted;
            $counts['created'] = $inserted;

            return $counts;
        });
    }

    /**
     * Calcula, sin escribir, qué propuestas faltan y cuántas matrículas caen
     * en cada situación. Una matrícula con propuesta cuenta como existente; si
     * el estudiante ya está en el año destino, como ya matriculado; después
     * se aplican las reglas por resultado.
     *
     * @return array{counts: array{created: int, existing: int, graduated: int, withdrawn: int, pending: int, without_rule: int, already_enrolled: int}, rows: list<array<string, int|null>>}
     */
    private function plan(AcademicYear $source, AcademicYear $target): array
    {
        $counts = ['created' => 0, 'existing' => 0, 'graduated' => 0, 'withdrawn' => 0, 'pending' => 0, 'without_rule' => 0, 'already_enrolled' => 0];
        $rows = [];

        $withProposal = DB::table('enrollment_proposals')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_proposals.source_enrollment_id')
            ->where('enrollments.academic_year_id', $source->getKey())
            ->pluck('enrollment_proposals.source_enrollment_id')
            ->flip();
        $enrolledInTarget = DB::table('enrollments')->where('academic_year_id', $target->getKey())->pluck('student_id')->flip();

        $enrollments = Enrollment::query()
            ->where('academic_year_id', $source->getKey())
            ->with(['grade:id,name,next_grade_id,is_final,requires_career', 'career:id,name,final_grade_id'])
            ->orderBy('id')
            ->get();

        $nextGrades = Grade::query()->with('careers')->whereIn('id', $enrollments->pluck('grade.next_grade_id')->filter()->unique())->get()->keyBy('id');

        foreach ($enrollments as $enrollment) {
            if ($withProposal->has($enrollment->id)) {
                $counts['existing']++;

                continue;
            }

            if ($enrolledInTarget->has($enrollment->student_id)) {
                $counts['already_enrolled']++;

                continue;
            }

            if ($enrollment->isWithdrawn()) {
                $counts['withdrawn']++;

                continue;
            }

            $gradeId = null;
            $careerId = $enrollment->career_id;

            // Orden de la especificación 10: egresa (carrera o último grado), avanza, sin regla.
            if ($enrollment->academic_result === null) {
                $counts['pending']++;
            } elseif ($enrollment->academic_result === AcademicResult::Failed) {
                $gradeId = $enrollment->grade_id;
            } elseif ($this->careerRules->graduates($enrollment)) {
                $counts['graduated']++;
            } elseif ($enrollment->grade->next_grade_id !== null) {
                $gradeId = $enrollment->grade->next_grade_id;
                $careerId = $this->careerRules->careerForAdvance($enrollment->career, $nextGrades->get($gradeId) ?? Grade::query()->with('careers')->findOrFail($gradeId));
            } else {
                $counts['without_rule']++;
            }

            if ($gradeId === null) {
                continue;
            }

            $counts['created']++;
            $rows[] = [
                'source_enrollment_id' => $enrollment->id,
                'student_id' => $enrollment->student_id,
                'grade_id' => $gradeId,
                'career_id' => $careerId,
                'shift_id' => $enrollment->shift_id,
                'section_id' => $enrollment->section_id,
            ];
        }

        return ['counts' => $counts, 'rows' => $rows];
    }

    /**
     * Propuesta creada a mano desde una matrícula del año de origen sin propuesta.
     *
     * @param  array{decision: string, grade_id?: int|string|null, career_id?: int|string|null, shift_id?: int|string|null, section_id?: int|string|null, notes?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function createManual(Enrollment $source, AcademicYear $target, array $data, User $user): EnrollmentProposal
    {
        $this->assertLaterYear($source->academicYear, $target);

        try {
            return DB::transaction(function () use ($source, $target, $data, $user): EnrollmentProposal {
                $locked = Enrollment::query()->lockForUpdate()->findOrFail($source->getKey());

                if (EnrollmentProposal::query()->where('source_enrollment_id', $locked->getKey())->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['source_enrollment_id' => 'Esta matrícula ya tiene una propuesta.']);
                }

                $proposal = new EnrollmentProposal($this->proposalData($data) + [
                    'source_enrollment_id' => $locked->getKey(),
                    'student_id' => $locked->student_id,
                    'target_academic_year_id' => $target->getKey(),
                    'created_by' => $user->getKey(),
                ]);
                $proposal->forceFill(['manually_set' => true])->save();

                return $proposal;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['source_enrollment_id' => 'Esta matrícula ya tiene una propuesta.']);
        }
    }

    /**
     * Corrige una propuesta en estado «Propuesta».
     *
     * @param  array{decision: string, grade_id?: int|string|null, career_id?: int|string|null, shift_id?: int|string|null, section_id?: int|string|null, notes?: string|null}  $data
     *
     * @throws ValidationException Si la propuesta ya no está en estado «Propuesta».
     */
    public function update(EnrollmentProposal $proposal, array $data, User $user): EnrollmentProposal
    {
        return DB::transaction(function () use ($proposal, $data, $user): EnrollmentProposal {
            $locked = $this->lockedProposed($proposal, 'editar');
            $locked->fill($this->proposalData($data))->forceFill(['updated_by' => $user->getKey(), 'manually_set' => true])->save();

            return $locked;
        });
    }

    /**
     * @throws ValidationException Si la propuesta no está en estado «Propuesta».
     */
    public function discard(EnrollmentProposal $proposal, User $user): void
    {
        DB::transaction(function () use ($proposal, $user): void {
            $this->lockedProposed($proposal, 'descartar')
                ->forceFill(['status' => ProposalStatus::Discarded, 'updated_by' => $user->getKey()])
                ->save();
        });
    }

    /**
     * @throws ValidationException Si la propuesta no está descartada.
     */
    public function restore(EnrollmentProposal $proposal, User $user): void
    {
        DB::transaction(function () use ($proposal, $user): void {
            $locked = EnrollmentProposal::query()->lockForUpdate()->findOrFail($proposal->getKey());

            if (! $locked->isDiscarded()) {
                throw ValidationException::withMessages(['proposal' => 'Solo se puede restaurar una propuesta descartada.']);
            }

            $locked->forceFill(['status' => ProposalStatus::Proposed, 'updated_by' => $user->getKey()])->save();
        });
    }

    /**
     * Confirma las propuestas indicadas; cada una en su propia transacción
     * con la propuesta bloqueada. Una que ya no está en «Propuesta» se omite.
     * Nunca crea cargos.
     *
     * Las carreras elegidas en la fila (`$careers`) se aplican dentro de la
     * transacción de cada propuesta, después de la comprobación de propuesta
     * desactualizada, y solo se guardan si la confirmación prospera. Solo se
     * aplican a una propuesta que matricula en un grado que exige carrera y
     * que no tiene carrera, o la tiene pero ese grado ya no la ofrece; en
     * cualquier otro caso se ignoran.
     *
     * @param  list<int|string>  $proposalIds
     * @param  string  $enrolledOn  Fecha de matrícula (Y-m-d) de las matrículas nuevas.
     * @param  array<int|string, int|string|null>  $careers  Id de carrera por id de propuesta.
     * @return array{created: int, linked: int, skipped: int, no_continue: int, failed: list<array{proposal: int, student: string, reason: string}>, warnings: list<string>}
     */
    public function confirm(array $proposalIds, string $enrolledOn, User $user, array $careers = []): array
    {
        $result = ['created' => 0, 'linked' => 0, 'skipped' => 0, 'no_continue' => 0, 'failed' => [], 'warnings' => []];
        $createdTargetIds = [];
        $ids = array_values(array_unique(array_map('intval', $proposalIds)));
        sort($ids);

        foreach ($ids as $id) {
            $outcome = $this->confirmWithRetry($id, $enrolledOn, $user, filled($careers[$id] ?? null) ? (int) $careers[$id] : null);

            if ($outcome['outcome'] === 'failed') {
                $result['failed'][] = ['proposal' => $id, 'student' => $outcome['student'], 'reason' => $outcome['reason']];
            } else {
                $result[$outcome['outcome']]++;

                if ($outcome['outcome'] === 'created') {
                    $createdTargetIds[$outcome['target_academic_year_id']] = true;
                }
            }
        }

        $result['warnings'] = $this->dateWarnings(array_keys($createdTargetIds), $enrolledOn);

        return $result;
    }

    /**
     * Confirma todas las propuestas en estado «Propuesta» del año de origen, y
     * del grado de origen si se indica.
     *
     * @return array{created: int, linked: int, skipped: int, no_continue: int, failed: list<array{proposal: int, student: string, reason: string}>, warnings: list<string>}
     */
    public function confirmAll(AcademicYear $source, ?int $gradeId, string $enrolledOn, User $user): array
    {
        // Miles de propuestas, cada una en su transacción, pueden pasar del límite por omisión.
        set_time_limit(300);

        $ids = EnrollmentProposal::query()
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_proposals.source_enrollment_id')
            ->where('enrollments.academic_year_id', $source->getKey())
            ->where('enrollment_proposals.status', ProposalStatus::Proposed->value)
            ->when($gradeId !== null, fn ($query) => $query->where('enrollments.grade_id', $gradeId))
            ->orderBy('enrollment_proposals.id')
            ->pluck('enrollment_proposals.id')
            ->all();

        return $this->confirm($ids, $enrolledOn, $user);
    }

    /**
     * Resumen por grado de origen del año: prematrículas pendientes,
     * matriculadas, que no continúan y matrículas elegibles sin prematrícula (misma condición que el paso 2 de la portada).
     * Solo salen los grados con algo que mostrar.
     *
     * @return list<array{grade: Grade, pending: int, enrolled: int, not_continuing: int, without_proposal: int}>
     */
    public function gradeSummary(AcademicYear $source): array
    {
        $proposed = ProposalStatus::Proposed->value;
        $confirmed = ProposalStatus::Confirmed->value;
        $discarded = ProposalStatus::Discarded->value;
        $enroll = ProposalDecision::Enroll->value;
        $counts = DB::table('enrollment_proposals')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_proposals.source_enrollment_id')
            ->where('enrollments.academic_year_id', $source->getKey())
            ->groupBy('enrollments.grade_id')
            ->selectRaw('enrollments.grade_id, COALESCE(SUM(enrollment_proposals.status = ?), 0) AS pending, COALESCE(SUM(enrollment_proposals.status = ? AND enrollment_proposals.decision = ?), 0) AS enrolled, COALESCE(SUM(enrollment_proposals.status = ? OR (enrollment_proposals.status = ? AND enrollment_proposals.decision <> ?)), 0) AS not_continuing', [$proposed, $confirmed, $enroll, $discarded, $confirmed, $enroll])
            ->get()
            ->keyBy('grade_id');
        $without = AcademicYearClosing::eligibleQuery($source->getKey())
            ->whereRaw('NOT '.AcademicYearClosing::HAS_PROPOSAL_SQL)
            ->groupBy('enrollments.grade_id')
            ->selectRaw('enrollments.grade_id, COUNT(*) AS total')
            ->pluck('total', 'grade_id');
        $rows = [];

        foreach (Grade::query()->whereIn('id', $counts->keys()->merge($without->keys())->unique())->orderBy('sort_order')->orderBy('name')->get() as $grade) {
            $rows[] = [
                'grade' => $grade,
                'pending' => (int) ($counts[$grade->id]->pending ?? 0),
                'enrolled' => (int) ($counts[$grade->id]->enrolled ?? 0),
                'not_continuing' => (int) ($counts[$grade->id]->not_continuing ?? 0),
                'without_proposal' => (int) ($without[$grade->id] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * Avisos (no bloquean) cuando la fecha de matrícula no cae dentro del año
     * calendario igual al año académico destino de las matrículas creadas.
     *
     * @param  list<int|string>  $targetIds
     * @return list<string>
     */
    private function dateWarnings(array $targetIds, string $enrolledOn): array
    {
        $date = Carbon::parse($enrolledOn);

        return AcademicYear::query()->whereIn('id', $targetIds)->orderBy('year')->pluck('year')
            ->filter(fn (int $year): bool => $year !== $date->year)
            ->map(fn (int $year): string => 'La fecha de matrícula '.$date->format('d/m/Y').' no está dentro del año académico '.$year.'.')
            ->values()
            ->all();
    }

    /**
     * Confirma una propuesta en su transacción. Ante un interbloqueo la
     * transacción completa se revierte y se reintenta hasta tres veces; si
     * persiste, la propuesta cuenta como fallida y el lote sigue. El reintento
     * es propio porque DB::transaction con intentos no reintenta cuando ya hay
     * una transacción abierta por fuera.
     *
     * @return array{outcome: string, student?: string, reason?: string, target_academic_year_id?: int}
     */
    private function confirmWithRetry(int $id, string $enrolledOn, User $user, ?int $careerId = null): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): array => $this->confirmOne($id, $enrolledOn, $user, $careerId));
            } catch (Throwable $e) {
                if (! $e instanceof DeadlockException && ! (new ConcurrencyErrorDetector)->causedByConcurrencyError($e)) {
                    throw $e;
                }

                if ($attempt >= self::CONFIRM_ATTEMPTS) {
                    $proposal = EnrollmentProposal::query()->with('student')->find($id);

                    return [
                        'outcome' => 'failed',
                        'student' => $proposal === null ? (string) $id : $proposal->student->last_names.', '.$proposal->student->first_names,
                        'reason' => 'Conflicto de concurrencia; intente de nuevo.',
                    ];
                }
            }
        }
    }

    /**
     * @return array{outcome: string, student?: string, reason?: string, target_academic_year_id?: int}
     */
    private function confirmOne(int $id, string $enrolledOn, User $user, ?int $careerId = null): array
    {
        $proposal = EnrollmentProposal::query()->lockForUpdate()->find($id);

        if ($proposal === null || ! $proposal->isProposed()) {
            return ['outcome' => 'skipped'];
        }

        if ($proposal->decision === ProposalDecision::DoesNotContinue) {
            $this->markConfirmed($proposal, null, $user);

            return ['outcome' => 'no_continue'];
        }

        $student = $proposal->student->last_names.', '.$proposal->student->first_names;
        $staleReason = $this->staleSourceReason($proposal);

        if ($staleReason !== null) {
            return ['outcome' => 'failed', 'student' => $student, 'reason' => $staleReason];
        }

        if ($careerId !== null) {
            $careerReason = $this->applyChosenCareer($proposal, $careerId, $user);

            if ($careerReason !== null) {
                return ['outcome' => 'failed', 'student' => $student, 'reason' => $careerReason];
            }
        }

        $existing = $this->enrollmentInTarget($proposal);

        if ($existing === null) {
            $reason = $this->unusableReason($proposal);

            if ($reason !== null) {
                return ['outcome' => 'failed', 'student' => $student, 'reason' => $reason];
            }

            try {
                $enrollment = DB::transaction(fn (): Enrollment => $this->createEnrollment($proposal, $enrolledOn));
            } catch (UniqueConstraintViolationException) {
                $existing = $this->enrollmentInTarget($proposal);

                if ($existing === null) {
                    return ['outcome' => 'failed', 'student' => $student, 'reason' => 'Ya existe una matrícula derivada de la matrícula de origen.'];
                }
            }

            if (isset($enrollment)) {
                $this->markConfirmed($proposal, $enrollment, $user);

                return ['outcome' => 'created', 'target_academic_year_id' => $proposal->target_academic_year_id];
            }
        }

        if (EnrollmentProposal::query()->where('created_enrollment_id', $existing->getKey())->exists()) {
            return ['outcome' => 'failed', 'student' => $student, 'reason' => 'El estudiante ya tiene una matrícula en el año destino enlazada a otra propuesta.'];
        }

        $this->markConfirmed($proposal, $existing, $user, self::ALREADY_ENROLLED_NOTE);

        return ['outcome' => 'linked'];
    }

    /**
     * Motivo por el que la matrícula de origen ya no respalda la propuesta,
     * con la matrícula bloqueada. Una retirada siempre invalida; sin resultado
     * o con otro grado solo invalida a las propuestas automáticas, porque las
     * creadas o corregidas a mano pueden apartarse a propósito de la regla.
     */
    private function staleSourceReason(EnrollmentProposal $proposal): ?string
    {
        $source = Enrollment::query()->lockForUpdate()->with(['grade', 'career'])->findOrFail($proposal->source_enrollment_id);

        // Una propuesta creada o editada a mano es una decisión deliberada (por
        // ejemplo, un retirado que regresa): no se compara con el origen.
        if ($proposal->manually_set) {
            return null;
        }

        if ($source->isWithdrawn()) {
            return 'La matrícula de origen fue retirada después de preparar la propuesta.';
        }

        if ($source->academic_result === null) {
            return 'La matrícula de origen ya no tiene resultado académico.';
        }

        $expectedGradeId = match (true) {
            $source->academic_result === AcademicResult::Failed => $source->grade_id,
            $this->careerRules->graduates($source) => null,
            default => $source->grade->next_grade_id,
        };

        return $expectedGradeId === $proposal->grade_id ? null : 'El resultado de la matrícula de origen cambió; revise la propuesta.';
    }

    /**
     * Asigna en memoria la carrera elegida en la fila; se guarda solo cuando
     * la confirmación guarda la propuesta, de modo que un fallo no la deja
     * guardada. Solo actúa si el grado exige carrera y la propuesta no tiene
     * una que ese grado ofrezca; en otro caso ignora lo enviado.
     */
    private function applyChosenCareer(EnrollmentProposal $proposal, int $careerId, User $user): ?string
    {
        $grade = $proposal->grade_id === null ? null : Grade::query()->with('careers')->find($proposal->grade_id);

        if ($grade === null || ! $grade->requires_career || ($proposal->career_id !== null && $grade->careers->contains('id', $proposal->career_id))) {
            return null;
        }

        $career = Career::query()->where('is_active', true)->find($careerId);

        if ($career === null) {
            return 'La carrera elegida no es válida.';
        }

        $violation = $this->careerRules->violation($grade, $career);

        if ($violation !== null) {
            return $violation;
        }

        $proposal->forceFill(['career_id' => $career->getKey(), 'manually_set' => true, 'updated_by' => $user->getKey()]);

        return null;
    }

    private function enrollmentInTarget(EnrollmentProposal $proposal): ?Enrollment
    {
        return Enrollment::query()
            ->where('student_id', $proposal->student_id)
            ->where('academic_year_id', $proposal->target_academic_year_id)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Motivo por el que la propuesta no se puede convertir en matrícula: el
     * grado y los catálogos elegidos deben estar activos, igual que al
     * matricular a mano, y la carrera debe cumplir la regla del grado.
     */
    private function unusableReason(EnrollmentProposal $proposal): ?string
    {
        $checks = [
            ['grade_id', Grade::class, 'grado'],
            ['career_id', Career::class, 'carrera'],
            ['shift_id', Shift::class, 'jornada'],
            ['section_id', Section::class, 'sección'],
        ];

        foreach ($checks as [$field, $model, $label]) {
            $id = $proposal->getAttribute($field);

            if ($id === null) {
                if ($field === 'grade_id') {
                    return 'La propuesta no tiene grado.';
                }

                continue;
            }

            $item = $model::query()->find($id);

            if ($item === null || ! $item->is_active) {
                return 'El '.$label.' elegido ya no está activo'.($item === null ? '' : ' ('.$item->name.')').'. Edite la propuesta.';
            }
        }

        return $this->careerRules->proposalViolation(
            Grade::query()->with('careers')->find($proposal->grade_id),
            $proposal->career_id === null ? null : Career::query()->find($proposal->career_id),
        );
    }

    private function createEnrollment(EnrollmentProposal $proposal, string $enrolledOn): Enrollment
    {
        $enrollment = new Enrollment([
            'student_id' => $proposal->student_id,
            'academic_year_id' => $proposal->target_academic_year_id,
            'grade_id' => $proposal->grade_id,
            'career_id' => $proposal->career_id,
            'shift_id' => $proposal->shift_id,
            'section_id' => $proposal->section_id,
            'enrolled_on' => $enrolledOn,
            'status' => EnrollmentStatus::Enrolled,
        ]);
        $enrollment->forceFill(['previous_enrollment_id' => $proposal->source_enrollment_id])->save();

        return $enrollment;
    }

    private function markConfirmed(EnrollmentProposal $proposal, ?Enrollment $enrollment, User $user, ?string $note = null): void
    {
        $notes = $proposal->notes;

        if ($note !== null) {
            $notes = $notes === null || $notes === '' ? $note : Str::limit($notes.' ('.$note.')', 255, '');
        }

        $proposal->forceFill([
            'status' => ProposalStatus::Confirmed,
            'created_enrollment_id' => $enrollment?->getKey(),
            'notes' => $notes,
            'confirmed_at' => now(),
            'confirmed_by' => $user->getKey(),
            'updated_by' => $user->getKey(),
        ])->save();
    }

    /**
     * Propuestas del año de origen con lo necesario para mostrarlas.
     *
     * @param  array{grade?: ?int, status?: ?string, decision?: ?string}  $filters
     * @return LengthAwarePaginator<int, EnrollmentProposal>
     */
    public function proposals(AcademicYear $source, array $filters = []): LengthAwarePaginator
    {
        return EnrollmentProposal::query()
            ->select('enrollment_proposals.*')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_proposals.source_enrollment_id')
            ->join('students', 'students.id', '=', 'enrollment_proposals.student_id')
            ->join('grades', 'grades.id', '=', 'enrollments.grade_id')
            ->where('enrollments.academic_year_id', $source->getKey())
            ->when(($filters['grade'] ?? null) !== null, fn ($query) => $query->where('enrollments.grade_id', $filters['grade']))
            ->when(($filters['status'] ?? null) !== null, fn ($query) => $query->where('enrollment_proposals.status', $filters['status']))
            ->when(($filters['decision'] ?? null) !== null, fn ($query) => $query->where('enrollment_proposals.decision', $filters['decision']))
            ->with(['student', 'sourceEnrollment.grade', 'targetAcademicYear', 'grade.careers', 'career', 'shift', 'section'])
            ->orderBy('grades.sort_order')
            ->orderBy('grades.name')
            ->orderBy('students.last_names')
            ->orderBy('students.first_names')
            ->orderBy('enrollment_proposals.id')
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();
    }

    /**
     * Fecha de matrícula que se ofrece al confirmar: el 20 de enero del año
     * destino de las propuestas listadas (el más antiguo si hay varios) o hoy
     * si esa fecha todavía es futura, porque no se admiten fechas futuras.
     * Requiere `targetAcademicYear` cargado.
     *
     * @param  Collection<int, EnrollmentProposal>  $proposals
     */
    public function suggestedEnrollmentDate(Collection $proposals): string
    {
        $today = now()->startOfDay();
        $targetYear = $proposals->map(fn (EnrollmentProposal $proposal): ?int => $proposal->targetAcademicYear?->year)->filter()->min();

        if ($targetYear === null) {
            return $today->toDateString();
        }

        $suggested = Carbon::create((int) $targetYear, 1, 20)->startOfDay();

        return ($suggested->greaterThan($today) ? $today : $suggested)->toDateString();
    }

    /**
     * Aviso de carrera de cada propuesta pendiente que matricula: «Falta elegir
     * la carrera» si el grado la exige y no hay una válida; si no, el motivo de
     * la regla (por ejemplo, carrera en un grado que no la lleva). Las
     * propuestas sin aviso no aparecen. Requiere `grade.careers` y `career`
     * cargados.
     *
     * @param  Collection<int, EnrollmentProposal>  $proposals
     * @return array<int, string> Por id de propuesta.
     */
    public function careerWarnings(Collection $proposals): array
    {
        $warnings = [];

        foreach ($proposals as $proposal) {
            if (! $proposal->isProposed() || $proposal->decision !== ProposalDecision::Enroll || $proposal->grade === null) {
                continue;
            }

            $message = $this->careerRules->violation($proposal->grade, $proposal->career);

            if ($message === null) {
                continue;
            }

            $warnings[$proposal->getKey()] = $proposal->grade->requires_career ? 'Falta elegir la carrera' : $message;
        }

        return $warnings;
    }

    /**
     * Matrículas del año de origen que no tienen propuesta (candidatas a una
     * propuesta manual).
     *
     * @return EloquentCollection<int, Enrollment>
     */
    public function enrollmentsWithoutProposal(AcademicYear $source, ?int $gradeId = null): EloquentCollection
    {
        return Enrollment::query()
            ->select('enrollments.*')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('grades', 'grades.id', '=', 'enrollments.grade_id')
            ->where('enrollments.academic_year_id', $source->getKey())
            ->whereNotIn('enrollments.id', DB::table('enrollment_proposals')->select('source_enrollment_id'))
            ->when($gradeId !== null, fn ($query) => $query->where('enrollments.grade_id', $gradeId))
            ->with(['student', 'grade'])
            ->orderBy('grades.sort_order')
            ->orderBy('grades.name')
            ->orderBy('students.last_names')
            ->orderBy('students.first_names')
            ->orderBy('enrollments.id')
            ->get();
    }

    /**
     * Saldo pendiente de cada estudiante de las propuestas en años anteriores
     * al año destino: monto de los cargos vigentes menos los pagos en recibos
     * emitidos. Informativo; consultas agregadas, sin una por estudiante.
     *
     * @param  Collection<int, EnrollmentProposal>  $proposals
     * @return array<int, string> Cadena decimal por id de estudiante.
     */
    public function previousBalances(Collection $proposals): array
    {
        $years = AcademicYear::query()
            ->whereIn('id', $proposals->pluck('target_academic_year_id')->unique())
            ->pluck('year', 'id');
        $balances = [];

        foreach ($proposals->groupBy('target_academic_year_id') as $targetId => $group) {
            $studentIds = $group->pluck('student_id')->unique()->values();
            $paid = DB::table('payments')
                ->join('receipts', 'receipts.id', '=', 'payments.receipt_id')
                ->where('receipts.status', ReceiptStatus::Issued->value)
                ->whereIn('payments.charge_id', DB::table('charges')->select('id')->whereIn('student_id', $studentIds))
                ->groupBy('payments.charge_id')
                ->selectRaw('payments.charge_id, SUM(payments.amount) AS paid');
            $pending = DB::table('charges')
                ->join('enrollments', 'enrollments.id', '=', 'charges.enrollment_id')
                ->join('academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
                ->leftJoinSub($paid, 'paid', 'paid.charge_id', '=', 'charges.id')
                ->whereNull('charges.voided_at')
                ->whereIn('charges.student_id', $studentIds)
                ->where('academic_years.year', '<', $years[$targetId])
                ->groupBy('charges.student_id')
                ->selectRaw('charges.student_id, SUM(charges.amount - COALESCE(paid.paid, 0)) AS pending')
                ->pluck('pending', 'student_id');

            foreach ($group as $proposal) {
                $balances[$proposal->student_id] = bcadd((string) ($pending[$proposal->student_id] ?? '0'), '0', 2);
            }
        }

        return $balances;
    }

    /**
     * @throws ValidationException
     */
    private function assertLaterYear(AcademicYear $source, AcademicYear $target): void
    {
        if ($target->year <= $source->year) {
            throw ValidationException::withMessages(['target_academic_year_id' => 'El año destino debe ser posterior al año que se cierra.']);
        }
    }

    /**
     * @throws ValidationException
     */
    private function lockedProposed(EnrollmentProposal $proposal, string $action): EnrollmentProposal
    {
        $locked = EnrollmentProposal::query()->lockForUpdate()->findOrFail($proposal->getKey());

        if (! $locked->isProposed()) {
            throw ValidationException::withMessages(['proposal' => "Solo se puede {$action} una propuesta en estado Propuesta."]);
        }

        return $locked;
    }

    /**
     * Normaliza los datos editables de una propuesta.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposalData(array $data): array
    {
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;

        return [
            'decision' => $data['decision'],
            'grade_id' => $data['grade_id'] ?? null,
            'career_id' => $data['career_id'] ?? null,
            'shift_id' => $data['shift_id'] ?? null,
            'section_id' => $data['section_id'] ?? null,
            'notes' => $notes === '' ? null : $notes,
        ];
    }
}
