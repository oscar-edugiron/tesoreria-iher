<?php

namespace App\Http\Requests;

use App\Enums\ReceiptStatus;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de recibos (reporte 6) y de su versión imprimible:
 * búsqueda, fecha inicial y final (opcionales; si van las dos, final igual o
 * posterior a la inicial y un máximo de 366 días), estado y cajero (este solo
 * con `reports.filter-cashier`; sin ese permiso se ignora). Los permisos de
 * acceso los comprueba el middleware de la ruta. Si falla, vuelve al listado
 * con los errores.
 */
class ReceiptListRequest extends FormRequest
{
    public const MAX_DAYS = 366;

    protected $redirectRoute = 'receipts.index';

    public function authorize(): bool
    {
        return true;
    }

    public function canFilterCashier(): bool
    {
        return $this->user()?->can('reports.filter-cashier') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $date = ['nullable', 'bail', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'];

        $rules = [
            'search' => ['nullable', 'string', 'max:100'],
            'from' => $date,
            'to' => $date,
            'status' => ['nullable', 'bail', 'string', Rule::in(array_map(fn (ReceiptStatus $status): string => $status->value, ReceiptStatus::cases()))],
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
            'search.string' => 'La búsqueda debe ser texto.',
            'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
            'from.string' => 'La fecha inicial no es válida.',
            'from.regex' => 'La fecha inicial debe tener el formato año-mes-día.',
            'from.date_format' => 'La fecha inicial no es válida.',
            'to.string' => 'La fecha final no es válida.',
            'to.regex' => 'La fecha final debe tener el formato año-mes-día.',
            'to.date_format' => 'La fecha final no es válida.',
            'status.string' => 'El estado seleccionado no es válido.',
            'status.in' => 'El estado seleccionado no es válido.',
            'cashier.integer' => 'El cajero seleccionado no es válido.',
            'cashier.min' => 'El cajero seleccionado no es válido.',
            'cashier.exists' => 'El cajero seleccionado no existe.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['from', 'to']) || $this->fromDate() === null || $this->toDate() === null) {
                    return;
                }

                if ($this->toDate()->lt($this->fromDate())) {
                    $validator->errors()->add('to', 'La fecha final no puede ser anterior a la inicial.');
                } elseif ($this->fromDate()->diffInDays($this->toDate()) + 1 > self::MAX_DAYS) {
                    $validator->errors()->add('to', 'El período no puede superar los '.self::MAX_DAYS.' días.');
                }
            },
        ];
    }

    public function searchTerm(): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) ($this->validated('search') ?? '')) ?? '');
    }

    public function fromDate(): ?Carbon
    {
        return $this->parseDate('from');
    }

    public function toDate(): ?Carbon
    {
        return $this->parseDate('to');
    }

    public function statusFilter(): ?ReceiptStatus
    {
        $status = $this->validated('status');

        return is_string($status) && $status !== '' ? ReceiptStatus::from($status) : null;
    }

    /**
     * El cajero elegido, solo con permiso de filtrar; null = todos.
     */
    public function cashierId(): ?int
    {
        if (! $this->canFilterCashier()) {
            return null;
        }

        $cashier = $this->validated('cashier');

        return $cashier === null || $cashier === '' ? null : (int) $cashier;
    }

    private function parseDate(string $key): ?Carbon
    {
        $value = $this->input($key);

        return is_string($value) && $value !== '' ? Carbon::createFromFormat('!Y-m-d', $value) : null;
    }
}
