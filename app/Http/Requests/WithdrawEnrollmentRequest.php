<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del retiro de una matrícula. El permiso lo comprueba el middleware de
 * la ruta; el estado de la matrícula se comprueba bajo bloqueo en el controlador.
 */
class WithdrawEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('withdrawal_reason');

        if (is_string($reason)) {
            $reason = trim($reason);
            $this->merge(['withdrawal_reason' => $reason === '' ? null : $reason]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Enrollment $enrollment */
        $enrollment = $this->route('enrollment');

        return [
            'withdrawn_on' => [
                'required',
                'bail',
                'date_format:Y-m-d',
                'before_or_equal:today',
                'after_or_equal:'.$enrollment->enrolled_on->toDateString(),
            ],
            'withdrawal_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'withdrawn_on.required' => 'Ingrese la fecha de retiro.',
            'withdrawn_on.date_format' => 'Ingrese una fecha de retiro válida.',
            'withdrawn_on.before_or_equal' => 'La fecha de retiro no puede ser futura.',
            'withdrawn_on.after_or_equal' => 'La fecha de retiro no puede ser anterior a la fecha de matrícula.',
            'withdrawal_reason.string' => 'El motivo debe ser texto.',
            'withdrawal_reason.max' => 'El motivo no puede superar los 255 caracteres.',
        ];
    }
}
