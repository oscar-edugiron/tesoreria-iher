<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Paso de búsqueda de la persona (por DNI o nombre) al registrar una
 * solicitud de documento.
 */
class SearchDocumentRequestPersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->input('search'))) {
            $value = trim(preg_replace('/\s+/u', ' ', $this->input('search')) ?? '');
            $data['search'] = $value === '' ? null : $value;
        }

        foreach (['student_id', 'new'] as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $data[$field] = null;
            }
        }

        $this->merge($data);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'student_id' => ['nullable', 'bail', 'integer', 'min:1', 'max:999999999999999999'],
            'new' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'search.string' => 'La búsqueda debe ser texto.',
            'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
            'student_id.integer' => 'Elija una persona válida.',
            'student_id.min' => 'Elija una persona válida.',
            'student_id.max' => 'Elija una persona válida.',
            'new.boolean' => 'La opción no es válida.',
        ];
    }
}
