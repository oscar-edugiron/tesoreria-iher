<?php

namespace App\Http\Requests;

use App\Models\Subsede;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos de una subsede (alta y edición). El permiso lo comprueba el
 * middleware de la ruta. Los textos se recortan y los opcionales vacíos se
 * guardan como nulos.
 */
class SubsedeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        foreach (['name', 'municipality', 'treasurer_name', 'phone'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
                $data[$field] = $field !== 'name' && $value === '' ? null : $value;
            }
        }

        $this->merge($data);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $current = $this->route('subsede');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('subsedes', 'name')->ignore($current instanceof Subsede ? $current->getKey() : null)],
            'municipality' => ['nullable', 'string', 'max:100'],
            'treasurer_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'name.string' => 'El nombre debe ser texto.',
            'name.max' => 'El nombre no puede superar los 100 caracteres.',
            'name.unique' => 'Ya existe una subsede con este nombre.',
            'municipality.string' => 'El municipio debe ser texto.',
            'municipality.max' => 'El municipio no puede superar los 100 caracteres.',
            'treasurer_name.string' => 'El nombre del tesorero debe ser texto.',
            'treasurer_name.max' => 'El nombre del tesorero no puede superar los 150 caracteres.',
            'phone.string' => 'El teléfono debe ser texto.',
            'phone.max' => 'El teléfono no puede superar los 20 caracteres.',
        ];
    }
}
