<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Motivo de la anulación de un recibo. El permiso lo comprueba el middleware
 * de la ruta.
 */
class VoidReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('void_reason');

        if (is_string($reason)) {
            $this->merge(['void_reason' => trim($reason)]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['void_reason' => ['required', 'bail', 'string', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'void_reason.required' => 'El motivo es obligatorio.',
            'void_reason.string' => 'El motivo debe ser texto.',
            'void_reason.max' => 'El motivo no puede superar los 255 caracteres.',
        ];
    }
}
