<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Motivo obligatorio para reabrir los resultados de un año. El permiso lo
 * comprueba el middleware de la ruta.
 */
class ReopenResultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Escriba el motivo de la reapertura.',
            'reason.string' => 'El motivo debe ser texto.',
            'reason.max' => 'El motivo no puede superar los 255 caracteres.',
        ];
    }
}
