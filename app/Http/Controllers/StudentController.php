<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\StudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Student;
use App\Services\CareerGradeRules;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $canFilterByEnrollment = $request->user()->can('enrollments.view');

        $rules = ['search' => ['nullable', 'string', 'max:100']];
        $messages = [
            'search.string' => 'La búsqueda debe ser texto.',
            'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
        ];

        if ($canFilterByEnrollment) {
            $rules['academic_year_id'] = ['nullable', 'integer', 'exists:academic_years,id'];
            $rules['grade_id'] = ['nullable', 'integer', 'exists:grades,id'];
            $messages += [
                'academic_year_id.integer' => 'Seleccione un año académico válido.',
                'academic_year_id.exists' => 'Seleccione un año académico válido.',
                'grade_id.integer' => 'Seleccione un grado válido.',
                'grade_id.exists' => 'Seleccione un grado válido.',
            ];
        }

        $data = $request->validate($rules, $messages);

        $search = trim(preg_replace('/\s+/u', ' ', $data['search'] ?? '') ?? '');
        $academicYearId = $canFilterByEnrollment ? ($data['academic_year_id'] ?? null) : null;
        $gradeId = $canFilterByEnrollment ? ($data['grade_id'] ?? null) : null;

        $students = Student::query()
            ->when($canFilterByEnrollment, fn (Builder $query) => $query->withExists([
                'enrollments as has_active_enrollment' => fn (Builder $enrollments) => $enrollments->current(),
            ]))
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->when(
                $academicYearId !== null || $gradeId !== null,
                fn (Builder $query) => $query->whereHas('enrollments', function (Builder $enrollments) use ($academicYearId, $gradeId): void {
                    $enrollments
                        ->when($academicYearId !== null, fn (Builder $query) => $query->where('academic_year_id', $academicYearId))
                        ->when($gradeId !== null, fn (Builder $query) => $query->where('grade_id', $gradeId));
                })
            )
            ->orderBy('last_names')
            ->orderBy('first_names')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('students.index', [
            'students' => $students,
            'statistics' => $this->statistics($canFilterByEnrollment),
            'search' => $search,
            'canFilterByEnrollment' => $canFilterByEnrollment,
            'academicYears' => $canFilterByEnrollment ? AcademicYear::query()->orderByDesc('year')->get() : collect(),
            'grades' => $canFilterByEnrollment ? Grade::query()->orderBy('sort_order')->orderBy('name')->get() : collect(),
            'selectedAcademicYearId' => $academicYearId === null ? null : (int) $academicYearId,
            'selectedGradeId' => $gradeId === null ? null : (int) $gradeId,
        ]);
    }

    /**
     * Conteos generales, independientes de la búsqueda y los filtros. Los de
     * matrícula solo se calculan para quien puede ver matrículas.
     *
     * @return array{total: int, enrolled: int|null, withoutEnrollment: int|null}
     */
    private function statistics(bool $includeEnrollments): array
    {
        $total = Student::query()->count();

        if (! $includeEnrollments) {
            return ['total' => $total, 'enrolled' => null, 'withoutEnrollment' => null];
        }

        $enrolled = Student::query()
            ->whereHas('enrollments', fn (Builder $enrollments) => $enrollments->current())
            ->count();

        return ['total' => $total, 'enrolled' => $enrolled, 'withoutEnrollment' => $total - $enrolled];
    }

    public function create(): View
    {
        return view('students.create');
    }

    public function store(StoreStudentRequest $request): RedirectResponse
    {
        $student = $this->saveRejectingDuplicateDni(fn (): Student => Student::create($this->studentData($request)));

        return redirect()->route('students.show', $student)->with('status', 'Estudiante registrado correctamente.');
    }

    public function show(Request $request, Student $student, CareerGradeRules $rules): View
    {
        $enrollments = $request->user()->can('enrollments.view')
            ? $student->enrollments()
                ->with(['academicYear', 'grade', 'career', 'shift', 'section'])
                ->get()
                ->sortByDesc(fn (Enrollment $enrollment): int => $enrollment->academicYear->year)
                ->values()
            : collect();

        $graduateIds = $enrollments
            ->filter(fn (Enrollment $enrollment): bool => $enrollment->isFinished() && $rules->graduates($enrollment))
            ->pluck('id')
            ->all();

        $documentRequests = $request->user()->can('document-requests.view')
            ? $student->documentRequests()->with(['chargeConcept', 'receipt'])->orderByDesc('created_at')->orderByDesc('id')->get()
            : collect();

        return view('students.show', ['student' => $student, 'enrollments' => $enrollments, 'graduateIds' => $graduateIds, 'documentRequests' => $documentRequests]);
    }

    public function edit(Student $student): View
    {
        return view('students.edit', ['student' => $student]);
    }

    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        $this->saveRejectingDuplicateDni(fn (): bool => $student->update($this->studentData($request)));

        return redirect()->route('students.show', $student)->with('status', 'Estudiante actualizado correctamente.');
    }

    /**
     * @return array<string, mixed>
     */
    private function studentData(StudentRequest $request): array
    {
        return $request->safe()->only(['dni', 'first_names', 'last_names', 'birth_date', 'phone', 'address']);
    }

    /**
     * Si otra petición simultánea guardó el mismo DNI después de validar, la
     * restricción única de la base de datos lo rechaza; se informa como error
     * de validación en vez de un error del servidor.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $save
     * @return TResult
     *
     * @throws ValidationException
     */
    private function saveRejectingDuplicateDni(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['dni' => 'Ya existe un estudiante registrado con este DNI.']);
        }
    }

    private function applySearch(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '\\%_').'%';
        $digits = preg_match('/^[\d\s-]+$/', $search) === 1 ? Student::normalizeDni($search) : '';

        $query->where(function (Builder $query) use ($like, $digits): void {
            $query->where('first_names', 'like', $like)
                ->orWhere('last_names', 'like', $like)
                ->orWhereRaw("concat(first_names, ' ', last_names) like ?", [$like])
                ->orWhereRaw("concat(last_names, ' ', first_names) like ?", [$like]);

            if ($digits !== '') {
                $query->orWhere('dni', 'like', '%'.$digits.'%');
            }
        });
    }
}
