<?php

namespace App\Services;

use App\Enums\AcademicResult;
use App\Enums\PrematriculaStatus;
use App\Enums\ProposalDecision;
use App\Enums\ProposalStatus;
use App\Enums\ReceiptStatus;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\EnrollmentProposal;
use App\Models\Grade;
use App\Models\Prematricula;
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
 * Transición de un año al siguiente: prepara propuestas de prematrícula a
 * partir de los resultados, las revisa y las confirma. Nunca crea cargos ni
 * toca cargos, pagos, recibos o tarifas.
 */
class PrematriculaTransition
{
    public const ALREADY_ENROLLED_NOTE = 'ya estaba matriculado';

    public const PAGE_SIZE = 100;

    private const CONFIRM_ATTEMPTS = 3;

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
     * @return array{created: int, existing: int, graduated: int, withdrawn: int, pending: int, without_rule: int, already_enrolled: int, blocked_debt: int, blocked_failed: int}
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
     * @return array{created: int, existing: int, graduated: int, withdrawn: int, pending: int, without_rule: int, already_enrolled: int, blocked_debt: int, blocked_failed: int}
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
     * Calcula, sin escribir, qué propuestas faltan y cuántas prematrículas caen
     * en cada situación. Una prematrícula con propuesta cuenta como existente; si
     * el estudiante ya está en el año destino, como ya matriculado; después
     * se aplican las reglas por resultado.
     *
     * @return array{counts: array{created: int, existing: int, graduated: int, withdrawn: int, pending: int, without_rule: int, already_enrolled: int, blocked_debt: int, blocked_failed: int}, rows: list<array<string, int|null>>}
     */
    private function plan(AcademicYear $source, AcademicYear $target): array
    {
        $counts = ['created' => 0, 'existing' => 0, 'graduated' => 0, 'withdrawn' => 0, 'pending' => 0, 'without_rule' => 0, 'already_enrolled' => 0, 'blocked_debt' => 0, 'blocked_failed' => 0];
        $rows = [];

        $withProposal = DB::table('enrollment_proposals')
            ->join('prematriculas', 'prematriculas.id', '=', 'enrollment_proposals.source_enrollment_id')
            ->where('prematriculas.academic_year_id', $source->getKey())
            ->pluck('enrollment_proposals.source_enrollment_id')
            ->flip();
        $enrolledInTarget = DB::table('prematriculas')->where('academic_year_id', $target->getKey())->pluck('student_id')->flip();

        $enrollments = Prematricula::query()
            ->where('academic_year_id', $source->getKey())
            ->with('grade:id,next_grade_id,is_final')
            ->orderBy('id')
            ->get();

        $debtors = $this->pendingDebtByStudent($enrollments->pluck('student_id'), $target);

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

            if ($enrollment->academic_result === null) {
                $counts['pending']++;
            } elseif (isset($debtors[(int) $enrollment->student_id])) {
                $counts['blocked_debt']++;
            } elseif ($enrollment->academic_result === AcademicResult::Failed) {
                $counts['blocked_failed']++;
            } elseif ($enrollment->grade->next_grade_id !== null) {
                $gradeId = $enrollment->grade->next_grade_id;
            } elseif ($enrollment->grade->is_final) {
                $counts['graduated']++;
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
                'career_id' => $enrollment->career_id,
                'shift_id' => $enrollment->shift_id,
                'section_id' => $enrollment->section_id,
            ];
        }

        return ['counts' => $counts, 'rows' => $rows];
    }

    /**
     * Propuesta creada a mano desde una prematrícula del año de origen sin propuesta.
     *
     * @param  array{decision: string, grade_id?: int|string|null, career_id?: int|string|null, shift_id?: int|string|null, section_id?: int|string|null, notes?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function createManual(Prematricula $source, AcademicYear $target, array $data, User $user): EnrollmentProposal
    {
        $this->assertLaterYear($source->academicYear, $target);

        try {
            return DB::transaction(function () use ($source, $target, $data, $user): EnrollmentProposal {
                $locked = Prematricula::query()->lockForUpdate()->findOrFail($source->getKey());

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
     * @param  list<int|string>  $proposalIds
     * @param  string  $enrolledOn  Fecha de matrícula (Y-m-d) de las prematrículas nuevas.
     * @return array{created: int, linked: int, skipped: int, no_continue: int, failed: list<array{proposal: int, student: string, reason: string}>, warnings: list<string>}
     */
    public function confirm(array $proposalIds, string $enrolledOn, User $user): array
    {
        $result = ['created' => 0, 'linked' => 0, 'skipped' => 0, 'no_continue' => 0, 'failed' => [], 'warnings' => []];
        $createdTargetIds = [];
        $ids = array_values(array_unique(array_map('intval', $proposalIds)));
        sort($ids);

        foreach ($ids as $id) {
            $outcome = $this->confirmWithRetry($id, $enrolledOn, $user);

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
     * Avisos (no bloquean) cuando la fecha de matrícula no cae dentro del año
     * calendario igual al año académico destino de las prematrículas creadas.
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
    private function confirmWithRetry(int $id, string $enrolledOn, User $user): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): array => $this->confirmOne($id, $enrolledOn, $user));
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
    private function confirmOne(int $id, string $enrolledOn, User $user): array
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

        $existing = $this->prematriculaInTarget($proposal);

        if ($existing === null) {
            $reason = $this->unusableReason($proposal);

            if ($reason !== null) {
                return ['outcome' => 'failed', 'student' => $student, 'reason' => $reason];
            }

            try {
                $enrollment = DB::transaction(fn (): Prematricula => $this->createPrematricula($proposal, $enrolledOn));
            } catch (UniqueConstraintViolationException) {
                $existing = $this->prematriculaInTarget($proposal);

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
     * Motivo por el que la prematrícula de origen ya no respalda la propuesta,
     * con la prematrícula bloqueada. Una retirada siempre invalida; sin resultado
     * o con otro grado solo invalida a las propuestas automáticas, porque las
     * creadas o corregidas a mano pueden apartarse a propósito de la regla.
     */
    private function staleSourceReason(EnrollmentProposal $proposal): ?string
    {
        $source = Prematricula::query()->lockForUpdate()->with('grade:id,next_grade_id')->findOrFail($proposal->source_enrollment_id);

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

        $expectedGradeId = $source->academic_result === AcademicResult::Failed ? $source->grade_id : $source->grade->next_grade_id;

        return $expectedGradeId === $proposal->grade_id ? null : 'El resultado de la matrícula de origen cambió; revise la propuesta.';
    }

    private function prematriculaInTarget(EnrollmentProposal $proposal): ?Prematricula
    {
        return Prematricula::query()
            ->where('student_id', $proposal->student_id)
            ->where('academic_year_id', $proposal->target_academic_year_id)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Motivo por el que la propuesta no se puede convertir en prematrícula: el
     * grado y los catálogos elegidos deben estar activos, igual que al
     * matricular a mano.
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

        return null;
    }

    private function createPrematricula(EnrollmentProposal $proposal, string $enrolledOn): Prematricula
    {
        $enrollment = new Prematricula([
            'student_id' => $proposal->student_id,
            'academic_year_id' => $proposal->target_academic_year_id,
            'grade_id' => $proposal->grade_id,
            'career_id' => $proposal->career_id,
            'shift_id' => $proposal->shift_id,
            'section_id' => $proposal->section_id,
            'enrolled_on' => $enrolledOn,
            'status' => PrematriculaStatus::Enrolled,
        ]);
        $enrollment->forceFill(['previous_enrollment_id' => $proposal->source_enrollment_id])->save();

        return $enrollment;
    }

    private function markConfirmed(EnrollmentProposal $proposal, ?Prematricula $enrollment, User $user, ?string $note = null): void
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
            ->join('prematriculas', 'prematriculas.id', '=', 'enrollment_proposals.source_enrollment_id')
            ->join('students', 'students.id', '=', 'enrollment_proposals.student_id')
            ->join('grades', 'grades.id', '=', 'prematriculas.grade_id')
            ->where('prematriculas.academic_year_id', $source->getKey())
            ->when(($filters['grade'] ?? null) !== null, fn ($query) => $query->where('prematriculas.grade_id', $filters['grade']))
            ->when(($filters['status'] ?? null) !== null, fn ($query) => $query->where('enrollment_proposals.status', $filters['status']))
            ->when(($filters['decision'] ?? null) !== null, fn ($query) => $query->where('enrollment_proposals.decision', $filters['decision']))
            ->with(['student', 'sourceEnrollment.grade', 'targetAcademicYear', 'grade', 'career', 'shift', 'section'])
            ->orderBy('grades.sort_order')
            ->orderBy('grades.name')
            ->orderBy('students.last_names')
            ->orderBy('students.first_names')
            ->orderBy('enrollment_proposals.id')
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();
    }

    /**
     * Prematrículas del año de origen que no tienen propuesta (candidatas a una
     * propuesta manual).
     *
     * @return EloquentCollection<int, Prematricula>
     */
    public function enrollmentsWithoutProposal(AcademicYear $source, ?int $gradeId = null): EloquentCollection
    {
        return Prematricula::query()
            ->select('prematriculas.*')
            ->join('students', 'students.id', '=', 'prematriculas.student_id')
            ->join('grades', 'grades.id', '=', 'prematriculas.grade_id')
            ->where('prematriculas.academic_year_id', $source->getKey())
            ->whereNotIn('prematriculas.id', DB::table('enrollment_proposals')->select('source_enrollment_id'))
            ->when($gradeId !== null, fn ($query) => $query->where('prematriculas.grade_id', $gradeId))
            ->with(['student', 'grade'])
            ->orderBy('grades.sort_order')
            ->orderBy('grades.name')
            ->orderBy('students.last_names')
            ->orderBy('students.first_names')
            ->orderBy('prematriculas.id')
            ->get();
    }

    /**
     * Estudiantes con deuda pendiente en años anteriores al destino: monto de
     * los cargos vigentes menos los pagos en recibos emitidos, igual que el
     * saldo informativo de las propuestas.
     *
     * @param  Collection<int, int|string>  $studentIds
     * @return array<int, true> Id de estudiante con deuda como clave.
     */
    private function pendingDebtByStudent(Collection $studentIds, AcademicYear $target): array
    {
        $studentIds = $studentIds->unique()->values();

        if ($studentIds->isEmpty()) {
            return [];
        }

        $paid = DB::table('payments')
            ->join('receipts', 'receipts.id', '=', 'payments.receipt_id')
            ->where('receipts.status', ReceiptStatus::Issued->value)
            ->whereIn('payments.charge_id', DB::table('charges')->select('id')->whereIn('student_id', $studentIds))
            ->groupBy('payments.charge_id')
            ->selectRaw('payments.charge_id, SUM(payments.amount) AS paid');

        return DB::table('charges')
            ->join('prematriculas', 'prematriculas.id', '=', 'charges.enrollment_id')
            ->join('academic_years', 'academic_years.id', '=', 'prematriculas.academic_year_id')
            ->leftJoinSub($paid, 'paid', 'paid.charge_id', '=', 'charges.id')
            ->whereNull('charges.voided_at')
            ->whereIn('charges.student_id', $studentIds)
            ->where('academic_years.year', '<', $target->year)
            ->groupBy('charges.student_id')
            ->havingRaw('SUM(charges.amount - COALESCE(paid.paid, 0)) > 0')
            ->pluck('charges.student_id')
            ->mapWithKeys(fn (int|string $id): array => [(int) $id => true])
            ->all();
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
                ->join('prematriculas', 'prematriculas.id', '=', 'charges.enrollment_id')
                ->join('academic_years', 'academic_years.id', '=', 'prematriculas.academic_year_id')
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
