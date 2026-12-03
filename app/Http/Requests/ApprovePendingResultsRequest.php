<?php

namespace App\Http\Requests;

use App\Models\AcademicYear;
use App\Services\AcademicYearClosing;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Marcar como Aprobado a los pendientes de un grado (y sección). El permiso lo
 * comprueba el middleware de la ruta; el cierre del año se vuelve a comprobar
 * bajo bloqueo en `AcademicYearClosing::approvePending()`.
 */
class ApprovePendingResultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'grade_id' => ['required', 'integer', 'exists:grades,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'grade_id.required' => 'Seleccione el grado.',
            'grade_id.integer' => 'El grado no es válido.',
            'grade_id.exists' => 'El grado seleccionado no existe.',
            'section_id.integer' => 'La sección no es válida.',
            'section_id.exists' => 'La sección seleccionada no existe.',
            'confirm.accepted' => 'Confirme que desea marcar como aprobados a los pendientes.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var AcademicYear $year */
            $year = $this->route('academicYear');

            if ($year->resultsAreClosed()) {
                $validator->errors()->add('results', AcademicYearClosing::CLOSED_MESSAGE);
            }
        }];
    }
}
