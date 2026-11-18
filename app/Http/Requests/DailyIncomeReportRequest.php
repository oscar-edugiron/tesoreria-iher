<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Filtros del reporte de ingresos diarios: fecha (hoy por defecto, no futura)
 * y cajero (solo con `reports.filter-cashier`; sin ese permiso se ignora y el
 * reporte se limita a los recibos del propio usuario). Los permisos de acceso
 * los comprueba el middleware de la ruta. Si falla, vuelve a la pantalla del
 * reporte con los errores.
 */
class DailyIncomeReportRequest extends FormRequest
{
    protected $redirectRoute = 'reports.daily';

    public function authorize(): bool
    {
        return true;
    }

    public function canFilterCashier(): bool
    {
        return $this->user()?->can('reports.filter-cashier') === true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [
            'date' => ['nullable', 'bail', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d', 'before_or_equal:'.now()->format('Y-m-d')],
        ];

        if ($this->canFilterCashier()) {
            $rules['cashier'] = ['nullable', 'bail', 'integer', 'min:1', 'exists:users,id'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.string' => 'La fecha no es válida.',
            'date.regex' => 'La fecha debe tener el formato año-mes-día.',
            'date.date_format' => 'La fecha no es válida.',
            'date.before_or_equal' => 'La fecha no puede ser futura.',
            'cashier.integer' => 'El cajero seleccionado no es válido.',
            'cashier.min' => 'El cajero seleccionado no es válido.',
            'cashier.exists' => 'El cajero seleccionado no existe.',
        ];
    }

    /**
     * La fecha pedida o hoy.
     */
    public function reportDate(): Carbon
    {
        $date = $this->validated('date');

        return is_string($date) && $date !== '' ? Carbon::createFromFormat('!Y-m-d', $date) : now()->startOfDay();
    }

    /**
     * El cajero a mostrar: el elegido (con permiso de filtrar) o, sin ese
     * permiso, el propio usuario. Null = todos.
     */
    public function cashierId(): ?int
    {
        if (! $this->canFilterCashier()) {
            return (int) $this->user()->getKey();
        }

        $cashier = $this->validated('cashier');

        return $cashier === null || $cashier === '' ? null : (int) $cashier;
    }
}
