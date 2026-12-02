<?php

namespace App\Http\Requests;

use App\Models\AcademicYear;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Año destino de las propuestas. El permiso lo comprueba el middleware de la
 * ruta; el servicio vuelve a comprobar que el destino sea posterior.
 */
class PrepareEnrollmentProposalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var AcademicYear $source */
        $source = $this->route('academicYear');

        return [
            'target_academic_year_id' => [
                'required',
                'bail',
                'integer',
                Rule::exists('academic_years', 'id')->where(fn (Builder $query) => $query->where('year', '>', $source->year)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_academic_year_id.required' => 'Seleccione el año destino.',
            'target_academic_year_id.integer' => 'Seleccione un año destino válido.',
            'target_academic_year_id.exists' => 'El año destino debe existir y ser posterior al año que se cierra.',
        ];
    }
}
