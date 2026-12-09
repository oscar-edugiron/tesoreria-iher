<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmar todas las propuestas pendientes del año o de un grado de origen.
 * El permiso lo comprueba el middleware de la ruta; el estado de cada
 * propuesta se comprueba bajo bloqueo al confirmar.
 */
class ConfirmAllEnrollmentProposalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (blank($this->input('enrolled_on'))) {
            $merge['enrolled_on'] = now()->toDateString();
        }

        if (is_string($this->input('grade_id')) && trim($this->input('grade_id')) === '') {
            $merge['grade_id'] = null;
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'confirm' => ['accepted'],
            'grade_id' => ['nullable', 'bail', 'regex:/^[0-9]{1,18}$/', 'exists:grades,id'],
            'enrolled_on' => ['required', 'bail', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function gradeId(): ?int
    {
        return $this->validated('grade_id') === null ? null : (int) $this->validated('grade_id');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm.accepted' => 'Marque la casilla para confirmar la matrícula de todas las prematrículas pendientes.',
            'grade_id.regex' => 'El grado no es válido.',
            'grade_id.exists' => 'El grado seleccionado no existe.',
            'enrolled_on.required' => 'Ingrese la fecha de matrícula.',
            'enrolled_on.date_format' => 'Ingrese una fecha de matrícula válida.',
            'enrolled_on.before_or_equal' => 'La fecha de matrícula no puede ser futura.',
        ];
    }
}
