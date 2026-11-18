<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtros de los reportes de saldos (estudiantes con saldo pendiente y general
 * por grado): año académico, grado, sección, carrera y jornada, todos
 * opcionales aquí (y la página del reporte de saldos pendientes) y validados contra los registros existentes. Si falta el año
 * el controlador usa el año por defecto; si falta el grado en el reporte por
 * grado se muestra el formulario con un aviso. Los permisos de acceso los
 * comprueba el middleware de la ruta. Si falla, vuelve a la pantalla del
 * reporte (la ruta de origen, sin «imprimir») con los errores.
 */
class BalanceReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function getRedirectUrl(): string
    {
        $name = $this->route()?->getName() ?? 'reports.pending';

        return route(str_ends_with($name, '.print') ? substr($name, 0, -6) : $name);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $id = fn (string $table): array => ['nullable', 'bail', 'integer', 'min:1', 'exists:'.$table.',id'];

        return [
            'academic_year_id' => $id('academic_years'),
            'grade_id' => $id('grades'),
            'section_id' => $id('sections'),
            'career_id' => $id('careers'),
            'shift_id' => $id('shifts'),
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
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
            'grade_id.integer' => 'El grado seleccionado no es válido.',
            'grade_id.min' => 'El grado seleccionado no es válido.',
            'grade_id.exists' => 'El grado seleccionado no existe.',
            'section_id.integer' => 'La sección seleccionada no es válida.',
            'section_id.min' => 'La sección seleccionada no es válida.',
            'section_id.exists' => 'La sección seleccionada no existe.',
            'career_id.integer' => 'La carrera seleccionada no es válida.',
            'career_id.min' => 'La carrera seleccionada no es válida.',
            'career_id.exists' => 'La carrera seleccionada no existe.',
            'shift_id.integer' => 'La jornada seleccionada no es válida.',
            'shift_id.min' => 'La jornada seleccionada no es válida.',
            'shift_id.exists' => 'La jornada seleccionada no existe.',
            'page.integer' => 'La página seleccionada no es válida.',
            'page.min' => 'La página seleccionada no es válida.',
            'page.max' => 'La página seleccionada no es válida.',
        ];
    }

    public function filterId(string $key): ?int
    {
        $value = $this->validated($key);

        return $value === null || $value === '' ? null : (int) $value;
    }
}
