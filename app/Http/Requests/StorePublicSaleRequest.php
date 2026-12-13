<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Services\PublicSaleRegistrar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos de una venta a consumidor final. El permiso lo comprueba el
 * middleware de la ruta. Solo valida el formato: el precio nunca viene del
 * formulario y que el concepto se pueda vender lo comprueba PublicSaleRegistrar
 * con el concepto bloqueado. Un concepto repetido se rechaza.
 */
class StorePublicSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Descarta las filas vacías, recorta textos y normaliza el token.
     */
    protected function prepareForValidation(): void
    {
        $lines = [];

        if (is_array($this->input('lines'))) {
            foreach ($this->input('lines') as $line) {
                if (! is_array($line)) {
                    continue;
                }

                $conceptId = $line['charge_concept_id'] ?? null;
                $quantity = $line['quantity'] ?? null;

                if (($conceptId === null || $conceptId === '') && ($quantity === null || $quantity === '')) {
                    continue;
                }

                $lines[] = ['charge_concept_id' => $conceptId, 'quantity' => $quantity];
            }
        }

        $data = ['lines' => $lines];

        foreach (['buyer_name', 'payment_reference'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $data[$field] = $value === '' ? null : $value;
            }
        }

        if (is_string($this->input('submission_token'))) {
            $data['submission_token'] = strtolower(trim($this->input('submission_token')));
        }

        $this->merge($data);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'bail', 'array', 'min:1', 'max:'.PublicSaleRegistrar::MAX_LINES],
            'lines.*.charge_concept_id' => ['required', 'bail', 'integer', 'min:1', 'max:999999999999999999', 'distinct'],
            'lines.*.quantity' => ['required', 'bail', 'integer', 'min:1', 'max:'.PublicSaleRegistrar::MAX_QUANTITY],
            'buyer_name' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', 'bail', Rule::enum(PaymentMethod::class)],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'submission_token' => ['required', 'bail', 'uuid'],
        ];
    }

    /**
     * Cantidad de cada concepto: id del concepto => cantidad.
     *
     * @return array<int, int>
     */
    public function quantities(): array
    {
        $quantities = [];

        foreach ($this->validated('lines') as $line) {
            $quantities[(int) $line['charge_concept_id']] = (int) $line['quantity'];
        }

        return $quantities;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'Agregue al menos una línea a la venta.',
            'lines.array' => 'Agregue al menos una línea a la venta.',
            'lines.min' => 'Agregue al menos una línea a la venta.',
            'lines.max' => 'La venta admite como máximo '.PublicSaleRegistrar::MAX_LINES.' líneas.',
            'lines.*.charge_concept_id.required' => 'Seleccione el concepto de cada línea.',
            'lines.*.charge_concept_id.integer' => 'Seleccione un concepto válido.',
            'lines.*.charge_concept_id.min' => 'Seleccione un concepto válido.',
            'lines.*.charge_concept_id.max' => 'Seleccione un concepto válido.',
            'lines.*.charge_concept_id.distinct' => 'No repita un concepto: sume sus cantidades en una sola línea.',
            'lines.*.quantity.required' => 'La cantidad es obligatoria.',
            'lines.*.quantity.integer' => 'La cantidad debe ser un número entero.',
            'lines.*.quantity.min' => 'La cantidad debe ser al menos 1.',
            'lines.*.quantity.max' => 'La cantidad no puede superar '.PublicSaleRegistrar::MAX_QUANTITY.'.',
            'buyer_name.string' => 'El nombre del comprador debe ser texto.',
            'buyer_name.max' => 'El nombre del comprador no puede superar los 255 caracteres.',
            'payment_method.required' => 'Seleccione la forma de pago.',
            'payment_method.enum' => 'Seleccione una forma de pago válida.',
            'payment_reference.string' => 'La referencia debe ser texto.',
            'payment_reference.max' => 'La referencia no puede superar los 100 caracteres.',
            'submission_token.required' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
            'submission_token.uuid' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
        ];
    }
}
