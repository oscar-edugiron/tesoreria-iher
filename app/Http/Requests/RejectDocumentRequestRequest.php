<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Motivo del rechazo de una solicitud de documento. El permiso lo comprueba el
 * middleware de la ruta.
 */
class RejectDocumentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('rejection_reason'))) {
            $this->merge(['rejection_reason' => trim($this->input('rejection_reason'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['rejection_reason' => ['required', 'bail', 'string', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rejection_reason.required' => 'El motivo es obligatorio.',
            'rejection_reason.string' => 'El motivo debe ser texto.',
            'rejection_reason.max' => 'El motivo no puede superar los 255 caracteres.',
        ];
    }
}
