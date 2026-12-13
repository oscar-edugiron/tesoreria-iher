<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Verificación de una solicitud de documento, con una matrícula de respaldo
 * opcional. El permiso lo comprueba el middleware de la ruta; que la matrícula
 * sea de la misma persona lo comprueba DocumentRequestRegistrar.
 */
class VerifyDocumentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('enrollment_id')) && trim($this->input('enrollment_id')) === '') {
            $this->merge(['enrollment_id' => null]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['enrollment_id' => ['nullable', 'bail', 'integer', 'min:1', 'max:999999999999999999', 'exists:enrollments,id']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'enrollment_id.integer' => 'Seleccione una matrícula válida.',
            'enrollment_id.min' => 'Seleccione una matrícula válida.',
            'enrollment_id.max' => 'Seleccione una matrícula válida.',
            'enrollment_id.exists' => 'Seleccione una matrícula válida.',
        ];
    }
}
