<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Filtros de los reportes por período (por período y por concepto): fecha
 * inicial y final, con final igual o posterior a la inicial y un máximo de 366
 * días. Si no se envía ninguna de las dos se usa el mes actual. Los permisos de
 * acceso los comprueba el middleware de la ruta. Si falla, vuelve a la
 * pantalla del reporte (la ruta de origen, sin «imprimir») con los errores.
 */
class PeriodReportRequest extends FormRequest
{
    public const MAX_DAYS = 366;

    public function authorize(): bool
    {
        return true;
    }

    protected function getRedirectUrl(): string
    {
        $name = $this->route()?->getName() ?? 'reports.period';

        return route(str_ends_with($name, '.print') ? substr($name, 0, -6) : $name);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('from') && ! $this->has('to')) {
            $this->merge([
                'from' => now()->startOfMonth()->format('Y-m-d'),
                'to' => now()->endOfMonth()->format('Y-m-d'),
            ]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $date = ['required', 'bail', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'];

        return [
            'from' => $date,
            'to' => [...$date, 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.required' => 'La fecha inicial es obligatoria.',
            'from.string' => 'La fecha inicial no es válida.',
            'from.regex' => 'La fecha inicial debe tener el formato año-mes-día.',
            'from.date_format' => 'La fecha inicial no es válida.',
            'to.required' => 'La fecha final es obligatoria.',
            'to.string' => 'La fecha final no es válida.',
            'to.regex' => 'La fecha final debe tener el formato año-mes-día.',
            'to.date_format' => 'La fecha final no es válida.',
            'to.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['from', 'to'])) {
                    return;
                }

                if ($this->fromDate()->diffInDays($this->toDate()) + 1 > self::MAX_DAYS) {
                    $validator->errors()->add('to', 'El período no puede superar los '.self::MAX_DAYS.' días.');
                }
            },
        ];
    }

    public function fromDate(): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', (string) $this->input('from'));
    }

    public function toDate(): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', (string) $this->input('to'));
    }
}
