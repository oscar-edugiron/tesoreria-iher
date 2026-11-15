<?php

namespace App\Http\Requests;

use App\Enums\ChargeConceptKind;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use ValueError;

/**
 * Datos de un «otro cobro». El permiso lo comprueba el middleware de la ruta.
 * Solo se aceptan conceptos activos de tipo «Otro»: matrícula, mensualidad y
 * libros únicamente se crean al generar los cargos de una matrícula.
 */
class StoreOtherChargeRequest extends FormRequest
{
    private const MIN_AMOUNT = '0.01';

    private const MAX_AMOUNT = '99999999.99';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('submission_token'))) {
            $this->merge(['submission_token' => strtolower(trim($this->input('submission_token')))]);
        }

        $description = $this->input('description');

        if (is_string($description)) {
            $this->merge(['description' => trim(preg_replace('/\s+/u', ' ', $description) ?? '')]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'charge_concept_id' => [
                'required',
                'bail',
                'integer',
                Rule::exists('charge_concepts', 'id')
                    ->where('is_active', true)
                    ->where('kind', ChargeConceptKind::Other->value),
            ],
            'submission_token' => ['required', 'bail', 'uuid'],
            'description' => ['required', 'bail', 'string', 'max:255'],
            'amount' => [
                'required',
                'bail',
                'numeric',
                'decimal:0,2',
                function (string $attribute, mixed $value, Closure $fail): void {
                    try {
                        if (bccomp((string) $value, self::MIN_AMOUNT, 2) < 0) {
                            $fail('El monto debe ser mayor que cero.');
                        } elseif (bccomp((string) $value, self::MAX_AMOUNT, 2) > 0) {
                            $fail('El monto no puede superar L 99,999,999.99.');
                        }
                    } catch (ValueError) {
                        $fail('El monto debe ser un número.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'charge_concept_id.required' => 'Seleccione el concepto de cobro.',
            'charge_concept_id.integer' => 'Seleccione un concepto de cobro válido.',
            'charge_concept_id.exists' => 'Seleccione un concepto de cobro activo de tipo Otro; matrícula, mensualidad y libros se crean al generar los cargos de una matrícula.',
            'submission_token.required' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
            'submission_token.uuid' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
            'description.required' => 'La descripción es obligatoria.',
            'description.string' => 'La descripción debe ser texto.',
            'description.max' => 'La descripción no puede superar los 255 caracteres.',
            'amount.required' => 'El monto es obligatorio.',
            'amount.numeric' => 'El monto debe ser un número.',
            'amount.decimal' => 'El monto debe tener como máximo 2 decimales.',
        ];
    }
}
