<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtro del reporte «Aportes por subsede»: año académico (opcional; sin él se
 * usa el año por defecto). Los permisos los comprueba el middleware de la
 * ruta. Si falla, vuelve a la pantalla del reporte (sin «imprimir»).
 */
class SubsedeReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function getRedirectUrl(): string
    {
        return route('reports.subsedes');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['academic_year_id' => ['nullable', 'bail', 'integer', 'min:1', 'exists:academic_years,id']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'academic_year_id.integer' => 'El año académico seleccionado no es válido.',
            'academic_year_id.min' => 'El año académico seleccionado no es válido.',
            'academic_year_id.exists' => 'El año académico seleccionado no existe.',
        ];
    }

    public function academicYearId(): ?int
    {
        $id = $this->validated('academic_year_id');

        return $id === null || $id === '' ? null : (int) $id;
    }
}
