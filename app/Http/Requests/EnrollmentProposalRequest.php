<?php

namespace App\Http\Requests;

use App\Enums\ProposalDecision;
use App\Models\EnrollmentProposal;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Reglas comunes para crear a mano y corregir una propuesta de matrícula. El
 * permiso lo comprueba el middleware de la ruta; el estado de la propuesta se
 * comprueba bajo bloqueo en `EnrollmentTransition`.
 */
abstract class EnrollmentProposalRequest extends FormRequest
{
    private const OPTIONAL_IDS = ['grade_id', 'career_id', 'shift_id', 'section_id'];

    /**
     * La propuesta que se corrige, o null al crear.
     */
    abstract protected function currentProposal(): ?EnrollmentProposal;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (self::OPTIONAL_IDS as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $normalized[$field] = null;
            }
        }

        if (is_string($this->input('notes'))) {
            $notes = trim($this->input('notes'));
            $normalized['notes'] = $notes === '' ? null : $notes;
        }

        $this->merge($normalized);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'bail', Rule::enum(ProposalDecision::class)],
            'grade_id' => [
                Rule::requiredIf(fn (): bool => $this->input('decision') === ProposalDecision::Enroll->value),
                'nullable',
                'bail',
                'integer',
                $this->activeOrCurrent('grades', 'grade_id'),
            ],
            'career_id' => ['nullable', 'bail', 'integer', $this->activeOrCurrent('careers', 'career_id')],
            'shift_id' => ['nullable', 'bail', 'integer', $this->activeOrCurrent('shifts', 'shift_id')],
            'section_id' => ['nullable', 'bail', 'integer', $this->activeOrCurrent('sections', 'section_id')],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Debe existir y estar activo; al corregir también se acepta el elemento
     * que la propuesta ya tenía, aunque se haya desactivado.
     */
    private function activeOrCurrent(string $table, string $field): Exists
    {
        $currentId = $this->currentProposal()?->getAttribute($field);

        return Rule::exists($table, 'id')->where(function (Builder $query) use ($currentId): void {
            $query->where(function (Builder $query) use ($currentId): void {
                $query->where('is_active', true);

                if ($currentId !== null) {
                    $query->orWhere('id', $currentId);
                }
            });
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => 'Seleccione la decisión.',
            'decision.enum' => 'Seleccione una decisión válida.',
            'grade_id.required' => 'Seleccione el grado en el que se matriculará.',
            'grade_id.integer' => 'Seleccione un grado válido.',
            'grade_id.exists' => 'Seleccione un grado válido.',
            'career_id.integer' => 'Seleccione una carrera válida.',
            'career_id.exists' => 'Seleccione una carrera válida.',
            'shift_id.integer' => 'Seleccione una jornada válida.',
            'shift_id.exists' => 'Seleccione una jornada válida.',
            'section_id.integer' => 'Seleccione una sección válida.',
            'section_id.exists' => 'Seleccione una sección válida.',
            'notes.string' => 'La nota debe ser texto.',
            'notes.max' => 'La nota no puede superar los 255 caracteres.',
        ];
    }
}
