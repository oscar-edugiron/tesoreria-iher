<?php

namespace App\Http\Controllers;

use App\Enums\EnrollmentStatus;
use App\Http\Requests\StoreEnrollmentRequest;
use App\Http\Requests\UpdateEnrollmentRequest;
use App\Http\Requests\WithdrawEnrollmentRequest;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Enrollment;
use App\Models\EnrollmentProposal;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Student;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrollmentController extends Controller
{
    public function create(Student $student): View
    {
        return view('enrollments.create', ['student' => $student, 'today' => now()->toDateString()] + $this->options(null));
    }

    public function store(StoreEnrollmentRequest $request, Student $student): RedirectResponse
    {
        $this->saveRejectingDuplicateYear(fn (): Enrollment => $student->enrollments()->create([
            ...$this->enrollmentData($request),
            'status' => EnrollmentStatus::Enrolled,
        ]));

        return redirect()->route('students.show', $student)->with('status', 'Matrícula registrada correctamente.');
    }

    public function edit(Enrollment $enrollment): View
    {
        $enrollment->load('student');

        return view('enrollments.edit', [
            'enrollment' => $enrollment,
            'student' => $enrollment->student,
            'hasCharges' => $enrollment->charges()->notVoided()->exists(),
        ] + $this->options($enrollment));
    }

    public function update(UpdateEnrollmentRequest $request, Enrollment $enrollment): RedirectResponse
    {
        $this->saveRejectingDuplicateYear(function () use ($request, $enrollment): void {
            DB::transaction(function () use ($request, $enrollment): void {
                $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->getKey());

                if ($locked->isWithdrawn()
                    && $locked->withdrawn_on !== null
                    && $request->string('enrolled_on')->toString() > $locked->withdrawn_on->toDateString()) {
                    throw ValidationException::withMessages(['enrolled_on' => 'La fecha de matrícula no puede ser posterior a la fecha de retiro.']);
                }

                $data = $this->enrollmentData($request);

                $this->rejectChangesTiedToTransition($locked, $data);

                if ($this->changesBilledFields($locked, $data) && $locked->charges()->notVoided()->exists()) {
                    throw ValidationException::withMessages(['academic_year_id' => 'No se puede cambiar el año, el grado ni la carrera de una matrícula que ya tiene cargos. Anule primero sus cargos.']);
                }

                $locked->update($data);
            });
        });

        return redirect()->route('students.show', $enrollment->student_id)->with('status', 'Matrícula actualizada correctamente.');
    }

    public function withdrawForm(Enrollment $enrollment): View|RedirectResponse
    {
        if (! $enrollment->isEnrolled()) {
            return redirect()->route('students.show', $enrollment->student_id)
                ->withErrors(['enrollment' => 'La matrícula ya está retirada.']);
        }

        $enrollment->load('student');

        return view('enrollments.withdraw', ['enrollment' => $enrollment, 'student' => $enrollment->student, 'today' => now()->toDateString()]);
    }

    public function withdraw(WithdrawEnrollmentRequest $request, Enrollment $enrollment): RedirectResponse
    {
        DB::transaction(function () use ($request, $enrollment): void {
            $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->getKey());

            if (! $locked->isEnrolled()) {
                throw ValidationException::withMessages(['enrollment' => 'La matrícula ya está retirada.'])
                    ->redirectTo(route('students.show', $enrollment->student_id));
            }

            if ($locked->academic_result !== null) {
                throw ValidationException::withMessages(['enrollment' => 'Quite primero el resultado académico de esta matrícula.'])
                    ->redirectTo(route('enrollments.withdraw.form', $enrollment));
            }

            if ($request->string('withdrawn_on')->toString() < $locked->enrolled_on->toDateString()) {
                throw ValidationException::withMessages(['withdrawn_on' => 'La fecha de retiro no puede ser anterior a la fecha de matrícula.'])
                    ->redirectTo(route('enrollments.withdraw.form', $enrollment));
            }

            $locked->update([
                'status' => EnrollmentStatus::Withdrawn,
                'withdrawn_on' => $request->string('withdrawn_on')->toString(),
                'withdrawal_reason' => $request->validated('withdrawal_reason'),
            ]);
        });

        return redirect()->route('students.show', $enrollment->student_id)->with('status', 'Retiro registrado correctamente.');
    }

    public function reenterForm(Enrollment $enrollment): View|RedirectResponse
    {
        if (! $enrollment->isWithdrawn()) {
            return redirect()->route('students.show', $enrollment->student_id)
                ->withErrors(['enrollment' => 'La matrícula no está retirada.']);
        }

        $enrollment->load(['student', 'academicYear', 'grade']);

        return view('enrollments.reenter', ['enrollment' => $enrollment, 'student' => $enrollment->student]);
    }

    public function reenter(Enrollment $enrollment): RedirectResponse
    {
        DB::transaction(function () use ($enrollment): void {
            $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->getKey());

            if (! $locked->isWithdrawn()) {
                throw ValidationException::withMessages(['enrollment' => 'La matrícula no está retirada.'])
                    ->redirectTo(route('students.show', $enrollment->student_id));
            }

            $locked->update([
                'status' => EnrollmentStatus::Enrolled,
                'withdrawn_on' => null,
                'withdrawal_reason' => null,
            ]);
        });

        return redirect()->route('students.show', $enrollment->student_id)->with('status', 'Reingreso registrado correctamente.');
    }

    /**
     * Indica si los datos cambian el año, el grado o la carrera, de los que
     * dependen las tarifas con que se generaron los cargos.
     *
     * @param  array<string, mixed>  $data
     */
    private function changesBilledFields(Enrollment $enrollment, array $data): bool
    {
        $toId = fn (mixed $value): ?int => $value === null || $value === '' ? null : (int) $value;

        return $toId($data['academic_year_id'] ?? null) !== $enrollment->academic_year_id
            || $toId($data['grade_id'] ?? null) !== $enrollment->grade_id
            || $toId($data['career_id'] ?? null) !== $enrollment->career_id;
    }

    /**
     * El año y el grado de una matrícula con resultado académico, o ligada a
     * una propuesta de transición como origen o como matrícula creada, no se
     * cambian: el resultado y la propuesta dependen de ellos.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function rejectChangesTiedToTransition(Enrollment $enrollment, array $data): void
    {
        $changed = array_values(array_filter(
            ['academic_year_id', 'grade_id'],
            fn (string $field): bool => (int) ($data[$field] ?? 0) !== $enrollment->getAttribute($field),
        ));

        if ($changed === []) {
            return;
        }

        $tied = $enrollment->academic_result !== null
            || EnrollmentProposal::query()
                ->where('source_enrollment_id', $enrollment->getKey())
                ->orWhere('created_enrollment_id', $enrollment->getKey())
                ->exists();

        if ($tied) {
            throw ValidationException::withMessages(array_fill_keys($changed, 'No se puede cambiar el año o el grado de una matrícula con resultado académico o con propuestas de transición.'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function enrollmentData(StoreEnrollmentRequest|UpdateEnrollmentRequest $request): array
    {
        return $request->safe()->only(['academic_year_id', 'grade_id', 'career_id', 'shift_id', 'section_id', 'enrolled_on']);
    }

    /**
     * Elementos para los select: solo activos y, al corregir, también los que
     * la matrícula ya tiene asignados aunque estén inactivos.
     *
     * @return array<string, mixed>
     */
    private function options(?Enrollment $enrollment): array
    {
        $usable = fn (string $field): Closure => function (Builder $query) use ($enrollment, $field): void {
            $query->where('is_active', true);

            if ($enrollment?->getAttribute($field) !== null) {
                $query->orWhere('id', $enrollment->getAttribute($field));
            }
        };

        return [
            'academicYears' => AcademicYear::query()->where($usable('academic_year_id'))->orderByDesc('year')->get(),
            'grades' => Grade::query()->where($usable('grade_id'))->orderBy('sort_order')->orderBy('name')->get(),
            'careers' => Career::query()->where($usable('career_id'))->with(['grades' => fn ($grades) => $grades->orderBy('sort_order')->orderBy('name')])->orderBy('name')->get(),
            'shifts' => Shift::query()->where($usable('shift_id'))->orderBy('name')->get(),
            'sections' => Section::query()->where($usable('section_id'))->orderBy('name')->get(),
        ];
    }

    /**
     * Si otra petición simultánea matriculó al estudiante en el mismo año
     * después de validar, la restricción única de la base de datos lo rechaza;
     * se informa como error de validación en vez de un error del servidor.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $save
     * @return TResult
     *
     * @throws ValidationException
     */
    private function saveRejectingDuplicateYear(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['academic_year_id' => 'El estudiante ya tiene una matrícula en este año académico.']);
        }
    }
}
