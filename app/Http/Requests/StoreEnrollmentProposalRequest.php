<?php

namespace App\Http\Requests;

use App\Models\AcademicYear;
use App\Models\EnrollmentProposal;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/**
 * Propuesta creada a mano desde una matrícula del año de origen.
 */
class StoreEnrollmentProposalRequest extends EnrollmentProposalRequest
{
    protected function currentProposal(): ?EnrollmentProposal
    {
        return null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var AcademicYear $source */
        $source = $this->route('academicYear');

        return [
            'source_enrollment_id' => [
                'required',
                'bail',
                'integer',
                Rule::exists('enrollments', 'id')->where('academic_year_id', $source->getKey()),
                Rule::unique('enrollment_proposals', 'source_enrollment_id'),
            ],
            'target_academic_year_id' => [
                'required',
                'bail',
                'integer',
                Rule::exists('academic_years', 'id')->where(fn (Builder $query) => $query->where('year', '>', $source->year)),
            ],
        ] + parent::rules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + [
            'source_enrollment_id.required' => 'Seleccione la matrícula de origen.',
            'source_enrollment_id.integer' => 'Seleccione una matrícula de origen válida.',
            'source_enrollment_id.exists' => 'La matrícula no pertenece a este año.',
            'source_enrollment_id.unique' => 'Esta matrícula ya tiene una propuesta.',
            'target_academic_year_id.required' => 'Seleccione el año destino.',
            'target_academic_year_id.integer' => 'Seleccione un año destino válido.',
            'target_academic_year_id.exists' => 'El año destino debe existir y ser posterior al año que se cierra.',
        ];
    }
}
