<?php

namespace App\Http\Requests;

use App\Enums\ReceiptStatus;
use App\Enums\SubsedeContributionConcept;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de entregas de subsedes: subsede, año académico,
 * concepto, estado y fechas inicial y final (si van las dos, la final igual o
 * posterior a la inicial). El permiso lo comprueba el middleware de la ruta.
 * Si falla, vuelve al listado con los errores.
 */
class SubsedeContributionListRequest extends FormRequest
{
    protected $redirectRoute = 'subsede-contributions.index';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $date = ['nullable', 'bail', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'];

        return [
            'subsede_id' => ['nullable', 'bail', 'integer', 'min:1', 'exists:subsedes,id'],
            'academic_year_id' => ['nullable', 'bail', 'integer', 'min:1', 'exists:academic_years,id'],
            'concept' => ['nullable', 'bail', 'string', Rule::in(array_map(fn (SubsedeContributionConcept $concept): string => $concept->value, SubsedeContributionConcept::cases()))],
            'status' => ['nullable', 'bail', 'string', Rule::in(array_map(fn (ReceiptStatus $status): string => $status->value, ReceiptStatus::cases()))],
            'from' => $date,
            'to' => $date,
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subsede_id.integer' => 'La subsede seleccionada no es válida.',
            'subsede_id.min' => 'La subsede seleccionada no es válida.',
            'subsede_id.exists' => 'La subsede seleccionada no existe.',
            'academic_year_id.integer' => 'El año académico seleccionado no es válido.',
            'academic_year_id.min' => 'El año académico seleccionado no es válido.',
            'academic_year_id.exists' => 'El año académico seleccionado no existe.',
            'concept.string' => 'El concepto seleccionado no es válido.',
            'concept.in' => 'El concepto seleccionado no es válido.',
            'status.string' => 'El estado seleccionado no es válido.',
            'status.in' => 'El estado seleccionado no es válido.',
            'from.string' => 'La fecha inicial no es válida.',
            'from.regex' => 'La fecha inicial debe tener el formato año-mes-día.',
            'from.date_format' => 'La fecha inicial no es válida.',
            'to.string' => 'La fecha final no es válida.',
            'to.regex' => 'La fecha final debe tener el formato año-mes-día.',
            'to.date_format' => 'La fecha final no es válida.',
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
                }
            },
        ];
    }

    public function fromDate(): ?Carbon
    {
        return $this->parseDate('from');
    }

    public function toDate(): ?Carbon
    {
        return $this->parseDate('to');
    }

    public function subsedeId(): ?int
    {
        return $this->idFilter('subsede_id');
    }

    public function academicYearId(): ?int
    {
        return $this->idFilter('academic_year_id');
    }

    public function conceptFilter(): ?SubsedeContributionConcept
    {
        $concept = $this->validated('concept');

        return is_string($concept) && $concept !== '' ? SubsedeContributionConcept::from($concept) : null;
    }

    public function statusFilter(): ?ReceiptStatus
    {
        $status = $this->validated('status');

        return is_string($status) && $status !== '' ? ReceiptStatus::from($status) : null;
    }

    private function idFilter(string $key): ?int
    {
        $value = $this->validated($key);

        return $value === null || $value === '' ? null : (int) $value;
    }

    private function parseDate(string $key): ?Carbon
    {
        $value = $this->input($key);

        return is_string($value) && $value !== '' ? Carbon::createFromFormat('!Y-m-d', $value) : null;
    }
}
