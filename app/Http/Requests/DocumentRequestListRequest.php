<?php

namespace App\Http\Requests;

use App\Enums\DocumentRequestStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Búsqueda y filtro del listado de solicitudes de documentos.
 */
class DocumentRequestListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        foreach (['search', 'status'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim(preg_replace('/\s+/u', ' ', $this->input($field)) ?? '');
                $data[$field] = $value === '' ? null : $value;
            }
        }

        $this->merge($data);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(DocumentRequestStatus::class)],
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
            'status.enum' => 'Seleccione un estado válido.',
        ];
    }

    public function searchTerm(): string
    {
        return $this->validated('search') ?? '';
    }

    public function statusFilter(): ?DocumentRequestStatus
    {
        $status = $this->validated('status');

        return $status === null ? null : DocumentRequestStatus::from($status);
    }
}
