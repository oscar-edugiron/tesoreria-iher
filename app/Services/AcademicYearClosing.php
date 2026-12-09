<?php

namespace App\Services;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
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

    public const CLOSED_MESSAGE = 'Los resultados de este año están cerrados.';

    public function __construct(private readonly CareerGradeRules $careerRules) {}

    /**
     * Años académicos del más reciente al más antiguo, con cuántas matrículas
     * tienen, cuántas siguen sin resultado y si sus resultados están cerrados.
     *
     * @return Collection<int, array{year: AcademicYear, total: int, pending: int, recorded: int, closed: bool}>
     */
    public function years(): Collection
    {
        $enrolled = EnrollmentStatus::Enrolled->value;

        $counts = DB::table('enrollments')
            ->selectRaw("academic_year_id, COUNT(*) AS total, COALESCE(SUM(status = '{$enrolled}' AND academic_result IS NULL), 0) AS pending, COALESCE(SUM(academic_result IS NOT NULL), 0) AS recorded")
            ->groupBy('academic_year_id')
            ->get()
            ->keyBy('academic_year_id');

        return AcademicYear::query()->orderByDesc('year')->get()->map(fn (AcademicYear $year): array => [
            'year' => $year,
            'total' => (int) ($counts[$year->id]->total ?? 0),
            'pending' => (int) ($counts[$year->id]->pending ?? 0),
            'recorded' => (int) ($counts[$year->id]->recorded ?? 0),
            'closed' => $year->resultsAreClosed(),
        ]);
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
