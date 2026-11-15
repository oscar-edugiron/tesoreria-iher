<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use ValueError;

/**
 * Datos de un cobro. El permiso lo comprueba el middleware de la ruta. Solo
 * valida el formato: que los cargos sean del estudiante y que cada monto no
 * supere lo pendiente lo comprueba PaymentRegistrar con los cargos bloqueados.
 */
class StorePaymentRequest extends FormRequest
{
    private const MIN_AMOUNT = '0.01';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Deja solo las filas marcadas (las demás se ignoran aunque traigan un
     * monto) y recorta la referencia.
     */
    protected function prepareForValidation(): void
    {
        $lines = [];

        if (is_array($this->input('lines'))) {
            foreach ($this->input('lines') as $chargeId => $line) {
                if (is_array($line) && filter_var($line['selected'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $lines[$chargeId] = $line;
                }
            }
        }

        $data = ['lines' => $lines];
        $reference = $this->input('payment_reference');

        if (is_string($reference)) {
            $reference = trim($reference);
            $data['payment_reference'] = $reference === '' ? null : $reference;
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
            'lines' => ['required', 'bail', 'array', 'min:1'],
            'lines.*.amount' => [
                'required',
                'bail',
                'numeric',
                'decimal:0,2',
                function (string $attribute, mixed $value, Closure $fail): void {
                    try {
                        if (bccomp((string) $value, self::MIN_AMOUNT, 2) < 0) {
                            $fail('El monto debe ser mayor que cero.');
                        }
                    } catch (ValueError) {
                        $fail('El monto debe ser un número.');
                    }
                },
            ],
            'payment_method' => ['required', 'bail', Rule::enum(PaymentMethod::class)],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'submission_token' => ['required', 'bail', 'uuid'],
        ];
    }

    /**
     * Los identificadores de cargo deben ser enteros positivos canónicos; con
     * claves como «05» o «5» a la vez un mismo cargo aparecería dos veces.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (array_keys($this->input('lines', [])) as $chargeId) {
                    if (preg_match('/^[1-9]\d{0,17}$/', (string) $chargeId) !== 1) {
                        $validator->errors()->add('lines', 'Seleccione cargos válidos.');

                        return;
                    }
                }
            },
        ];
    }

    /**
     * Monto de cada cargo marcado: id del cargo => monto con dos decimales.
     *
     * @return array<int, string>
     */
    public function amounts(): array
    {
        $amounts = [];

        foreach ($this->validated('lines') as $chargeId => $line) {
            $amounts[(int) $chargeId] = bcadd((string) $line['amount'], '0', 2);
        }

        return $amounts;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'Seleccione al menos un cargo.',
            'lines.array' => 'Seleccione al menos un cargo.',
            'lines.min' => 'Seleccione al menos un cargo.',
            'lines.*.amount.required' => 'El monto es obligatorio.',
            'lines.*.amount.numeric' => 'El monto debe ser un número.',
            'lines.*.amount.decimal' => 'El monto debe tener como máximo 2 decimales.',
            'payment_method.required' => 'Seleccione la forma de pago.',
            'payment_method.enum' => 'Seleccione una forma de pago válida.',
            'payment_reference.string' => 'La referencia debe ser texto.',
            'payment_reference.max' => 'La referencia no puede superar los 100 caracteres.',
            'submission_token.required' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
            'submission_token.uuid' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
        ];
    }
}
