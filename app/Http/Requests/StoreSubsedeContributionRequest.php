<?php

namespace App\Http\Requests;

use App\Enums\SubsedeContributionConcept;
use App\Models\AcademicYear;
use App\Models\Subsede;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use ValueError;

/**
 * Datos de una entrega de subsede. El permiso lo comprueba el middleware de
 * la ruta. Valida el formato y las reglas de los meses según el concepto; que
 * la subsede siga activa en el momento de guardar lo comprueba
 * SubsedeContributionRegistrar con la subsede bloqueada.
 */
class StoreSubsedeContributionRequest extends FormRequest
{
    private const MIN_AMOUNT = '0.01';

    private const MAX_AMOUNT = '99999999.99';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        foreach (['delivered_by', 'notes', 'amount'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = trim($this->input($field));
            }
        }

        if (($data['notes'] ?? null) === '') {
            $data['notes'] = null;
        }

        if (is_string($this->input('submission_token'))) {
            $data['submission_token'] = strtolower(trim($this->input('submission_token')));
        }

        $this->merge($data);
    }

    private function isMonthlyContribution(): bool
    {
        return $this->input('concept') === SubsedeContributionConcept::MonthlyContribution->value;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'subsede_id' => ['required', 'bail', 'integer', Rule::exists('subsedes', 'id')->where('is_active', true)],
            'academic_year_id' => ['required', 'bail', 'integer', 'exists:academic_years,id'],
            'concept' => ['required', 'bail', Rule::enum(SubsedeContributionConcept::class)],
            'months' => $this->isMonthlyContribution() ? ['required', 'array', 'min:1'] : ['prohibited'],
            'months.*' => ['integer', 'between:2,11'],
            'students_count' => ['required', 'bail', 'integer', 'between:1,100000'],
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
            'delivered_by' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:255'],
            'submission_token' => ['required', 'bail', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subsede_id.required' => 'Seleccione la subsede.',
            'subsede_id.integer' => 'Seleccione una subsede activa.',
            'subsede_id.exists' => 'Seleccione una subsede activa.',
            'academic_year_id.required' => 'Seleccione el año académico.',
            'academic_year_id.integer' => 'El año académico seleccionado no es válido.',
            'academic_year_id.exists' => 'El año académico seleccionado no existe.',
            'concept.required' => 'Seleccione el concepto.',
            'concept.enum' => 'Seleccione un concepto válido.',
            'months.required' => 'Seleccione al menos un mes.',
            'months.array' => 'Seleccione al menos un mes.',
            'months.min' => 'Seleccione al menos un mes.',
            'months.prohibited' => 'Solo el aporte de mensualidad lleva meses.',
            'months.*.integer' => 'Seleccione meses válidos, de febrero a noviembre.',
            'months.*.between' => 'Seleccione meses válidos, de febrero a noviembre.',
            'students_count.required' => 'La cantidad de estudiantes es obligatoria.',
            'students_count.integer' => 'La cantidad de estudiantes debe ser un número entero.',
            'students_count.between' => 'La cantidad de estudiantes debe estar entre 1 y 100,000.',
            'amount.required' => 'El monto es obligatorio.',
            'amount.numeric' => 'El monto debe ser un número.',
            'amount.decimal' => 'El monto debe tener como máximo 2 decimales.',
            'delivered_by.required' => 'Indique quién entrega el dinero.',
            'delivered_by.string' => 'Quien entrega debe ser texto.',
            'delivered_by.max' => 'Quien entrega no puede superar los 150 caracteres.',
            'notes.string' => 'Las observaciones deben ser texto.',
            'notes.max' => 'Las observaciones no pueden superar los 255 caracteres.',
            'submission_token.required' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
            'submission_token.uuid' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
        ];
    }

    public function subsede(): Subsede
    {
        return Subsede::query()->findOrFail((int) $this->validated('subsede_id'));
    }

    public function academicYear(): AcademicYear
    {
        return AcademicYear::query()->findOrFail((int) $this->validated('academic_year_id'));
    }

    public function concept(): SubsedeContributionConcept
    {
        return SubsedeContributionConcept::from($this->validated('concept'));
    }

    /**
     * Los meses elegidos (vacío si el concepto no lleva meses).
     *
     * @return list<int>
     */
    public function months(): array
    {
        return array_map('intval', (array) ($this->validated('months') ?? []));
    }

    public function amount(): string
    {
        return bcadd((string) $this->validated('amount'), '0', 2);
    }
}
