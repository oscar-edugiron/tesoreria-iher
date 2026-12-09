<?php

namespace App\Services;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use App\Enums\ProposalStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cierre académico de un año: resultados de las matrículas y su resumen.
 * Nunca toca cargos, pagos, recibos ni tarifas.
 */
class AcademicYearClosing
{
    public const PAGE_SIZE = 100;

    public const HAS_PROPOSAL_SQL = 'EXISTS (SELECT 1 FROM enrollment_proposals ep WHERE ep.source_enrollment_id = enrollments.id)';

    public const CLOSED_MESSAGE = 'Los resultados de este año están cerrados.';

    public function __construct(private readonly CareerGradeRules $careerRules) {}

    /**
     * Años académicos del más reciente al más antiguo, con cuántas matrículas
     * tienen, cuántas siguen sin resultado y si sus resultados están cerrados.
     * Incluye también las cifras de los cuatro pasos del cierre (`steps`) y el
     * año siguiente si existe (`next`).
     *
     * @return Collection<int, array{year: AcademicYear, total: int, pending: int, recorded: int, closed: bool, next: ?AcademicYear, next_number: int, steps: list<array<string, mixed>>, current_step: ?int}>
     */
    public function years(): Collection
    {
        $years = AcademicYear::query()->orderByDesc('year')->get();
        $byNumber = $years->keyBy('year');
        $stats = $this->stats();

        return $years->map(function (AcademicYear $year) use ($stats, $byNumber): array {
            $next = $byNumber->get($year->year + 1);
            $steps = $this->steps($year, $stats[$year->id] ?? [], $next);

            return [
                'year' => $year,
                'total' => (int) ($stats[$year->id]['total'] ?? 0),
                'pending' => (int) ($stats[$year->id]['pending'] ?? 0),
                'recorded' => (int) ($stats[$year->id]['recorded'] ?? 0),
                'closed' => $year->resultsAreClosed(),
                'next' => $next,
                'next_number' => $year->year + 1,
                'steps' => $steps,
                'current_step' => collect($steps)->firstWhere('status', 'current')['number'] ?? null,
            ];
        });
    }

    /**
     * Los cuatro pasos de un solo año, para la barra de pasos de las pantallas.
     *
     * @return list<array<string, mixed>>
     */
    public function stepsFor(AcademicYear $year): array
    {
        $next = AcademicYear::query()->where('year', $year->year + 1)->first();

        return $this->steps($year, $this->stats($year->id)[$year->id] ?? [], $next);
    }

    /**
     * Pasos: 1 Resultados, 2 Prematrícula, 3 Confirmar matrícula y 4 Cerrar
     * resultados. Estado de cada uno: `done` (nada pendiente), `current` (el
     * primero no terminado con sentido), `todo` (no terminado, posterior al
     * actual) o `muted` (aún no tiene sentido). Son una guía: no bloquean nada.
     *
     * @param  array<string, int>  $stats
     * @return list<array{number: int, key: string, title: string, status: string, done: int, total: int, percent: int, note: string}>
     */
    private function steps(AcademicYear $year, array $stats, ?AcademicYear $next): array
    {
        $enrolled = (int) ($stats['enrolled'] ?? 0);
        $recordedEnrolled = (int) ($stats['recorded_enrolled'] ?? 0);
        $eligible = (int) ($stats['eligible'] ?? 0);
        $withProposal = (int) ($stats['with_proposal'] ?? 0);
        $proposals = (int) ($stats['proposals'] ?? 0);
        $confirmed = (int) ($stats['confirmed'] ?? 0);
        $closed = $year->resultsAreClosed();

        $steps = [
            [
                'number' => 1, 'key' => 'results', 'title' => 'Resultados',
                'done' => $recordedEnrolled, 'total' => $enrolled,
                'complete' => $enrolled > 0 && $recordedEnrolled >= $enrolled,
                'muted' => $enrolled === 0,
                'note' => $enrolled === 0 ? 'No hay estudiantes matriculados.' : ($recordedEnrolled >= $enrolled ? 'Todos tienen resultado.' : ($enrolled - $recordedEnrolled).' sin resultado.'),
            ],
            [
                'number' => 2, 'key' => 'proposals', 'title' => 'Prematrícula',
                'done' => $withProposal, 'total' => $eligible,
                'complete' => $next !== null && $eligible > 0 && $withProposal >= $eligible,
                'muted' => $eligible === 0,
                'note' => $eligible === 0 ? 'Aún no hay elegibles: registre resultados primero.' : ($next === null ? 'Falta crear el año '.($year->year + 1).'.' : ($withProposal >= $eligible ? 'Todos los elegibles tienen prematrícula.' : ($eligible - $withProposal).' sin prematrícula.')),
            ],
            [
                'number' => 3, 'key' => 'confirm', 'title' => 'Confirmar matrícula',
                'done' => $confirmed, 'total' => $proposals,
                'complete' => $proposals > 0 && $confirmed >= $proposals,
                'muted' => $proposals === 0,
                'note' => $proposals === 0 ? 'Aún no hay prematrículas: genérelas primero.' : ($confirmed >= $proposals ? 'Todas las prematrículas están confirmadas.' : ($proposals - $confirmed).' por confirmar.'),
            ],
            [
                'number' => 4, 'key' => 'close', 'title' => 'Cerrar resultados',
                'done' => $closed ? 1 : 0, 'total' => 1,
                'complete' => $closed,
                'muted' => false,
                'note' => $closed ? 'Resultados cerrados.' : 'Resultados abiertos.',
            ],
        ];

        $currentFound = false;

        return array_map(function (array $step) use (&$currentFound): array {
            if ($step['complete']) {
                $status = 'done';
            } elseif ($step['muted']) {
                $status = 'muted';
            } elseif (! $currentFound) {
                $status = 'current';
                $currentFound = true;
            } else {
                $status = 'todo';
            }

            return [
                'number' => $step['number'],
                'key' => $step['key'],
                'title' => $step['title'],
                'status' => $status,
                'done' => $step['done'],
                'total' => $step['total'],
                'percent' => $step['total'] > 0 ? (int) floor($step['done'] * 100 / $step['total']) : 0,
                'note' => $step['note'],
            ];
        }, $steps);
    }

    /**
     * Cifras agregadas por año (pocas consultas, sin recorrer estudiantes):
     * matrículas, matriculados con y sin resultado, elegibles a prematrícula y
     * cuántos ya la tienen, y prematrículas vigentes y confirmadas.
     *
     * Elegible: matriculado con resultado que ya tiene prematrícula o que la
     * recibiría (reprobado, o aprobado que no egresa y su grado tiene siguiente)
     * y todavía no está matriculado en el año siguiente.
     *
     * @return array<int, array<string, int>>
     */
    private function stats(?int $yearId = null): array
    {
        $enrolled = EnrollmentStatus::Enrolled->value;
        $discarded = ProposalStatus::Discarded->value;
        $confirmedStatus = ProposalStatus::Confirmed->value;
        $stats = [];

        $counts = DB::table('enrollments')
            ->when($yearId !== null, fn ($query) => $query->where('academic_year_id', $yearId))
            ->selectRaw('academic_year_id, COUNT(*) AS total, COALESCE(SUM(status = ? AND academic_result IS NULL), 0) AS pending, COALESCE(SUM(academic_result IS NOT NULL), 0) AS recorded, COALESCE(SUM(status = ?), 0) AS enrolled, COALESCE(SUM(status = ? AND academic_result IS NOT NULL), 0) AS recorded_enrolled', [$enrolled, $enrolled, $enrolled])
            ->groupBy('academic_year_id')
            ->get();

        foreach ($counts as $row) {
            $stats[(int) $row->academic_year_id] = [
                'total' => (int) $row->total, 'pending' => (int) $row->pending, 'recorded' => (int) $row->recorded,
                'enrolled' => (int) $row->enrolled, 'recorded_enrolled' => (int) $row->recorded_enrolled,
            ];
        }

        $hasProposal = self::HAS_PROPOSAL_SQL;

        $eligible = self::eligibleQuery($yearId)
            ->groupBy('enrollments.academic_year_id')
            ->selectRaw("enrollments.academic_year_id, COUNT(*) AS eligible, COALESCE(SUM({$hasProposal}), 0) AS with_proposal")
            ->get();

        foreach ($eligible as $row) {
            $stats[(int) $row->academic_year_id]['eligible'] = (int) $row->eligible;
            $stats[(int) $row->academic_year_id]['with_proposal'] = (int) $row->with_proposal;
        }

        $proposals = DB::table('enrollment_proposals')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_proposals.source_enrollment_id')
            ->when($yearId !== null, fn ($query) => $query->where('enrollments.academic_year_id', $yearId))
            ->where('enrollment_proposals.status', '<>', $discarded)
            ->groupBy('enrollments.academic_year_id')
            ->selectRaw('enrollments.academic_year_id, COUNT(*) AS proposals, COALESCE(SUM(enrollment_proposals.status = ?), 0) AS confirmed', [$confirmedStatus])
            ->get();

        foreach ($proposals as $row) {
            $stats[(int) $row->academic_year_id]['proposals'] = (int) $row->proposals;
            $stats[(int) $row->academic_year_id]['confirmed'] = (int) $row->confirmed;
        }

        return $stats;
    }

    /**
     * Matrículas elegibles a prematrícula (una sola definición, compartida por
     * el paso 2 de la portada y el resumen por grado). Elegible: matriculado
     * con resultado que ya tiene prematrícula o que la recibiría (reprobado, o
     * aprobado que no egresa y su grado tiene siguiente) y todavía no está
     * matriculado en el año siguiente. Une `grades`, `careers` y
     * `academic_years as ay`; sin agrupar ni seleccionar columnas.
     */
    public static function eligibleQuery(?int $yearId = null): QueryBuilder
    {
        $failed = AcademicResult::Failed->value;
        $graduates = CareerGradeRules::graduatesSql();
        $hasProposal = self::HAS_PROPOSAL_SQL;
        $inNextYear = 'EXISTS (SELECT 1 FROM enrollments en JOIN academic_years an ON an.id = en.academic_year_id WHERE en.student_id = enrollments.student_id AND an.year = ay.year + 1)';

        return DB::table('enrollments')
            ->join('grades', 'grades.id', '=', 'enrollments.grade_id')
            ->leftJoin('careers', 'careers.id', '=', 'enrollments.career_id')
            ->join('academic_years as ay', 'ay.id', '=', 'enrollments.academic_year_id')
            ->when($yearId !== null, fn ($query) => $query->where('enrollments.academic_year_id', $yearId))
            ->where('enrollments.status', EnrollmentStatus::Enrolled->value)
            ->whereNotNull('enrollments.academic_result')
            ->whereRaw("({$hasProposal} OR (NOT {$inNextYear} AND (enrollments.academic_result = ? OR (NOT {$graduates} AND grades.next_grade_id IS NOT NULL))))", [$failed]);
    }

    /**
     * Matrículas del año con lo necesario para mostrarlas, ordenadas por grado,
     * sección y apellidos, de 100 en 100.
     *
     * @return LengthAwarePaginator<int, Enrollment>
     */
    public function enrollments(AcademicYear $year, ?int $gradeId = null, ?int $sectionId = null): LengthAwarePaginator
    {
        return Enrollment::query()
            ->select('enrollments.*')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('grades', 'grades.id', '=', 'enrollments.grade_id')
            ->leftJoin('sections', 'sections.id', '=', 'enrollments.section_id')
            ->where('enrollments.academic_year_id', $year->id)
            ->when($gradeId !== null, fn ($query) => $query->where('enrollments.grade_id', $gradeId))
            ->when($sectionId !== null, fn ($query) => $query->where('enrollments.section_id', $sectionId))
            ->with(['student', 'grade.careers', 'career', 'section'])
            ->orderBy('grades.sort_order')
            ->orderBy('grades.name')
            ->orderByRaw('sections.name IS NULL')
            ->orderBy('sections.name')
            ->orderBy('students.last_names')
            ->orderBy('students.first_names')
            ->orderBy('enrollments.id')
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();
    }

    /**
     * Totales del año y por grado (solo grados con matrículas):
     * egresados (carrera que termina en su grado o grado final, la misma regla
     * que `CareerGradeRules::graduates()`), aprobados que avanzan (no egresan y
     * su grado tiene siguiente), aprobados en grado sin regla, reprobados, retirados, pendientes
     * (matriculados sin resultado) y total.
     *
     * También desglosa los egresados por carrera y grado (`graduates_by_career`).
     *
     * @return array{totals: array<string, int>, grades: list<array<string, int|string>>, graduates_by_career: list<array{career: string, grade: string, total: int}>}
     */
    public function summary(AcademicYear $year): array
    {
        $enrolled = EnrollmentStatus::Enrolled->value;
        $withdrawn = EnrollmentStatus::Withdrawn->value;
        $approved = AcademicResult::Approved->value;
        $failed = AcademicResult::Failed->value;
        $graduates = CareerGradeRules::graduatesSql();

        $rows = DB::table('enrollments')
            ->join('grades', 'grades.id', '=', 'enrollments.grade_id')
            ->leftJoin('careers', 'careers.id', '=', 'enrollments.career_id')
            ->where('enrollments.academic_year_id', $year->id)
            ->groupBy('grades.id', 'grades.name', 'grades.sort_order')
            ->orderBy('grades.sort_order')
            ->orderBy('grades.name')
            ->orderBy('grades.id')
            ->selectRaw("grades.id, grades.name,
                COALESCE(SUM(enrollments.academic_result = '{$approved}' AND NOT {$graduates} AND grades.next_grade_id IS NOT NULL), 0) AS advancing,
                COALESCE(SUM(enrollments.academic_result = '{$approved}' AND {$graduates}), 0) AS graduated,
                COALESCE(SUM(enrollments.academic_result = '{$approved}' AND NOT {$graduates} AND grades.next_grade_id IS NULL), 0) AS approved_without_rule,
                COALESCE(SUM(enrollments.academic_result = '{$failed}'), 0) AS failed,
                COALESCE(SUM(enrollments.status = '{$withdrawn}'), 0) AS withdrawn,
                COALESCE(SUM(enrollments.status = '{$enrolled}' AND enrollments.academic_result IS NULL), 0) AS pending,
                COUNT(*) AS total")
            ->get();

        $keys = ['advancing', 'graduated', 'approved_without_rule', 'failed', 'withdrawn', 'pending', 'total'];
        $totals = array_fill_keys($keys, 0);
        $grades = [];

        foreach ($rows as $row) {
            $grade = ['id' => (int) $row->id, 'name' => $row->name];

            foreach ($keys as $key) {
                $grade[$key] = (int) $row->{$key};
                $totals[$key] += $grade[$key];
            }

            $grades[] = $grade;
        }

        $byCareer = DB::table('enrollments')
            ->join('grades', 'grades.id', '=', 'enrollments.grade_id')
            ->leftJoin('careers', 'careers.id', '=', 'enrollments.career_id')
            ->where('enrollments.academic_year_id', $year->id)
            ->where('enrollments.academic_result', $approved)
            ->whereRaw($graduates)
            ->groupBy('careers.id', 'careers.name', 'grades.id', 'grades.name', 'grades.sort_order')
            ->orderByRaw('careers.name IS NULL')
            ->orderBy('careers.name')
            ->orderBy('grades.sort_order')
            ->orderBy('grades.id')
            ->selectRaw('careers.name AS career, grades.name AS grade, COUNT(*) AS total')
            ->get()
            ->map(fn (object $row): array => ['career' => $row->career ?? 'Sin carrera', 'grade' => $row->grade, 'total' => (int) $row->total])
            ->all();

        return ['totals' => $totals, 'grades' => $grades, 'graduates_by_career' => $byCareer];
    }

    /**
     * Matrículas que no cumplen la regla de carrera del grado (carrera en un
     * grado que no la lleva, o grado que la exige sin una válida), con el
     * motivo. Requiere `grade.careers` y `career` cargados.
     *
     * @param  iterable<Enrollment>  $enrollments
     * @return array<int, string> Por id de matrícula.
     */
    public function careerWarnings(iterable $enrollments): array
    {
        $warnings = [];

        foreach ($enrollments as $enrollment) {
            $message = $this->careerRules->violation($enrollment->grade, $enrollment->career);

            if ($message !== null) {
                $warnings[$enrollment->getKey()] = $message;
            }
        }

        return $warnings;
    }

    /**
     * Matrículas del año que siguen sin resultado (matriculadas, sin resultado).
     */
    public function pendingCount(AcademicYear $year): int
    {
        return Enrollment::query()
            ->where('academic_year_id', $year->getKey())
            ->where('status', EnrollmentStatus::Enrolled->value)
            ->whereNull('academic_result')
            ->count();
    }

    /**
     * Cierra los resultados del año, aunque haya pendientes. No toca
     * propuestas, cobros ni anulaciones.
     *
     * @return int Cuántas matrículas seguían sin resultado al cerrar.
     *
     * @throws ValidationException Si ya estaba cerrado.
     */
    public function close(AcademicYear $year, User $user): int
    {
        return DB::transaction(function () use ($year, $user): int {
            $locked = AcademicYear::query()->lockForUpdate()->findOrFail($year->getKey());

            if ($locked->resultsAreClosed()) {
                throw ValidationException::withMessages(['year' => self::CLOSED_MESSAGE]);
            }

            $pending = $this->pendingCount($locked);
            $locked->forceFill(['results_closed_at' => now(), 'results_closed_by' => $user->getKey()])->save();

            return $pending;
        });
    }

    /**
     * Reabre los resultados del año y guarda quién, cuándo y por qué.
     *
     * @throws ValidationException Si el año no estaba cerrado.
     */
    public function reopen(AcademicYear $year, string $reason, User $user): void
    {
        DB::transaction(function () use ($year, $reason, $user): void {
            $locked = AcademicYear::query()->lockForUpdate()->findOrFail($year->getKey());

            if (! $locked->resultsAreClosed()) {
                throw ValidationException::withMessages(['year' => 'Los resultados de este año no están cerrados.']);
            }

            $locked->forceFill([
                'results_closed_at' => null,
                'results_closed_by' => null,
                'results_reopened_at' => now(),
                'results_reopened_by' => $user->getKey(),
                'results_reopen_reason' => $reason,
            ])->save();
        });
    }

    /**
     * Guarda un lote de resultados en una transacción. Solo actualiza las
     * matrículas cuyo resultado u observación cambió; al volver a «Pendiente»
     * limpia resultado, fecha, autor y observación.
     *
     * @param  array<int|string, array{result?: ?string, notes?: ?string}>  $results  Por id de matrícula.
     * @return int Cuántas matrículas se actualizaron.
     *
     * @throws ValidationException Si el año está cerrado o una matrícula no es de este año o no está matriculada.
     */
    public function recordResults(AcademicYear $year, array $results, User $user): int
    {
        return DB::transaction(function () use ($year, $results, $user): int {
            $lockedYear = AcademicYear::query()->lockForUpdate()->findOrFail($year->getKey());

            if ($lockedYear->resultsAreClosed()) {
                throw ValidationException::withMessages(['results' => self::CLOSED_MESSAGE]);
            }

            $enrollments = Enrollment::query()
                ->where('academic_year_id', $year->getKey())
                ->whereIn('id', array_map('intval', array_keys($results)))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $saved = 0;

            foreach ($results as $id => $row) {
                $enrollment = $enrollments->get((int) $id);

                if ($enrollment === null || ! $enrollment->isEnrolled()) {
                    throw ValidationException::withMessages(['results' => 'La matrícula '.$id.' no pertenece a este año o no está matriculada.']);
                }

                $result = filled($row['result'] ?? null) ? AcademicResult::from($row['result']) : null;
                $notes = filled($row['notes'] ?? null) ? trim((string) $row['notes']) : null;

                if ($result === null && $notes !== null) {
                    throw ValidationException::withMessages(['results' => 'No se puede guardar una observación sin resultado (matrícula '.$id.').']);
                }

                if ($enrollment->academic_result === $result && $enrollment->result_notes === $notes) {
                    continue;
                }

                $enrollment->forceFill([
                    'academic_result' => $result,
                    'result_recorded_at' => $result === null ? null : now(),
                    'result_recorded_by' => $result === null ? null : $user->getKey(),
                    'result_notes' => $notes,
                ])->save();

                $saved++;
            }

            return $saved;
        });
    }

    /**
     * Matrículas del año, de un grado (y una sección si se indica), que siguen
     * pendientes: matriculadas y sin resultado.
     */
    public function pendingCountFor(AcademicYear $year, ?int $gradeId = null, ?int $sectionId = null): int
    {
        return $this->pendingQuery($year, $gradeId, $sectionId)->count();
    }

    /**
     * Marca como Aprobado, con un solo UPDATE, a las matrículas del año (de un
     * grado y una sección, si se indican; si no, de todo el año) que siguen
     * matriculadas y sin resultado.
     * Nunca toca las que ya tienen resultado ni las retiradas, y no cambia las
     * observaciones.
     *
     * @return int Cuántas matrículas se actualizaron.
     *
     * @throws ValidationException Si el año está cerrado.
     */
    public function approvePending(AcademicYear $year, ?int $gradeId, ?int $sectionId, User $user): int
    {
        return DB::transaction(function () use ($year, $gradeId, $sectionId, $user): int {
            $lockedYear = AcademicYear::query()->lockForUpdate()->findOrFail($year->getKey());

            if ($lockedYear->resultsAreClosed()) {
                throw ValidationException::withMessages(['results' => self::CLOSED_MESSAGE]);
            }

            return $this->pendingQuery($lockedYear, $gradeId, $sectionId)->update([
                'academic_result' => AcademicResult::Approved->value,
                'result_recorded_at' => now(),
                'result_recorded_by' => $user->getKey(),
            ]);
        });
    }

    /**
     * @return Builder<Enrollment>
     */
    private function pendingQuery(AcademicYear $year, ?int $gradeId, ?int $sectionId): Builder
    {
        return Enrollment::query()
            ->where('academic_year_id', $year->getKey())
            ->when($gradeId !== null, fn (Builder $query) => $query->where('grade_id', $gradeId))
            ->when($sectionId !== null, fn (Builder $query) => $query->where('section_id', $sectionId))
            ->where('status', EnrollmentStatus::Enrolled->value)
            ->whereNull('academic_result');
    }
}
