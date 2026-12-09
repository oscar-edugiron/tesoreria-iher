<?php

namespace App\Http\Requests;

use App\Models\Career;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Student;
use App\Services\CareerGradeRules;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Reglas comunes para matricular y corregir matrículas. El permiso lo
 * comprueba el middleware de la ruta.
 */
abstract class EnrollmentRequest extends FormRequest
{
    /**
     * Campos opcionales que, vacíos, se guardan como null.
     */
    private const OPTIONAL_IDS = ['career_id', 'shift_id', 'section_id'];

    /**
     * El estudiante dueño de la matrícula.
     */
    abstract protected function currentStudent(): Student;

    /**
     * La matrícula que se está corrigiendo, o null al matricular.
     */
    abstract protected function currentEnrollment(): ?Enrollment;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (self::OPTIONAL_IDS as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $normalized[$field] = null;
            }
        }

        $this->merge($normalized);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $enrollment = $this->currentEnrollment();

        return [
            'academic_year_id' => [
                'required',
                'bail',
                'integer',
                $this->activeOrCurrent('academic_years', 'academic_year_id'),
                Rule::unique('enrollments', 'academic_year_id')
                    ->where('student_id', $this->currentStudent()->getKey())
                    ->ignore($enrollment),
            ],
            'grade_id' => ['required', 'bail', 'integer', $this->activeOrCurrent('grades', 'grade_id')],
            'career_id' => ['nullable', 'bail', 'integer', $this->activeOrCurrent('careers', 'career_id')],
            'shift_id' => ['nullable', 'bail', 'integer', $this->activeOrCurrent('shifts', 'shift_id')],
            'section_id' => ['nullable', 'bail', 'integer', $this->activeOrCurrent('sections', 'section_id')],
            'enrolled_on' => ['required', 'bail', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
     * Debe existir y estar activo; al corregir también se acepta el elemento
     * que la matrícula ya tenía, aunque se haya desactivado.
     */
    private function activeOrCurrent(string $table, string $field): Exists
    {
        $currentId = $this->currentEnrollment()?->getAttribute($field);

        return Rule::exists($table, 'id')->where(function (Builder $query) use ($currentId): void {
            $query->where(function (Builder $query) use ($currentId): void {
                $query->where('is_active', true);

                if ($currentId !== null) {
                    $query->orWhere('id', $currentId);
                }
            });
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'academic_year_id.required' => 'Seleccione el año académico.',
            'academic_year_id.integer' => 'Seleccione un año académico válido.',
            'academic_year_id.exists' => 'Seleccione un año académico válido.',
            'academic_year_id.unique' => 'El estudiante ya tiene una matrícula en este año académico.',
            'grade_id.required' => 'Seleccione el grado.',
            'grade_id.integer' => 'Seleccione un grado válido.',
            'grade_id.exists' => 'Seleccione un grado válido.',
            'career_id.integer' => 'Seleccione una carrera válida.',
            'career_id.exists' => 'Seleccione una carrera válida.',
            'shift_id.integer' => 'Seleccione una jornada válida.',
            'shift_id.exists' => 'Seleccione una jornada válida.',
            'section_id.integer' => 'Seleccione una sección válida.',
            'section_id.exists' => 'Seleccione una sección válida.',
            'enrolled_on.required' => 'Ingrese la fecha de matrícula.',
            'enrolled_on.date_format' => 'Ingrese una fecha de matrícula válida.',
            'enrolled_on.before_or_equal' => 'La fecha de matrícula no puede ser futura.',
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateCareerRule($validator),
            function (Validator $validator): void {
                $enrollment = $this->currentEnrollment();

                if ($validator->errors()->has('enrolled_on')
                    || $enrollment === null
                    || ! $enrollment->isWithdrawn()
                    || $enrollment->withdrawn_on === null) {
                    return;
                }

                if ($this->string('enrolled_on')->toString() > $enrollment->withdrawn_on->toDateString()) {
                    $validator->errors()->add('enrolled_on', 'La fecha de matrícula no puede ser posterior a la fecha de retiro.');
                }
            },
        ];
    }

    /**
     * La carrera debe cumplir la regla del grado (especificación 10). Al
     * corregir solo se comprueba si cambian el grado o la carrera: una
     * matrícula antigua que no la cumple puede seguir corrigiéndose en lo demás.
     */
    private function validateCareerRule(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['grade_id', 'career_id'])) {
            return;
        }

        $enrollment = $this->currentEnrollment();
        $gradeId = (int) $this->input('grade_id');
        $careerId = $this->filled('career_id') ? (int) $this->input('career_id') : null;

        if ($enrollment !== null && $enrollment->grade_id === $gradeId && $enrollment->career_id === $careerId) {
            return;
        }

        $message = app(CareerGradeRules::class)->violation(
            Grade::query()->with('careers')->find($gradeId),
            $careerId === null ? null : Career::query()->find($careerId),
        );

        if ($message !== null) {
            $validator->errors()->add('career_id', $message);
        }
    }
}
