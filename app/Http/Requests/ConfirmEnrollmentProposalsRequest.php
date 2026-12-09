<?php

namespace App\Http\Requests;

use App\Models\AcademicYear;
use App\Models\EnrollmentProposal;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmación de propuestas, en lote o una sola (ruta con `{proposal}`), con
 * la fecha de las matrículas nuevas. El permiso lo comprueba el middleware de
 * la ruta; el estado de cada propuesta se comprueba bajo bloqueo.
 */
class ConfirmEnrollmentProposalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (blank($this->input('enrolled_on'))) {
            $this->merge(['enrolled_on' => now()->toDateString()]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'enrolled_on' => ['required', 'bail', 'date_format:Y-m-d', 'before_or_equal:today'],
            'careers' => ['nullable', 'array'],
            'careers.*' => ['nullable', 'regex:/^[0-9]{1,18}$/'],
        ];

        if ($this->route('proposal') === null) {
            $rules['proposals'] = ['required', 'array'];
            $rules['proposals.*'] = ['regex:/^[0-9]{1,18}$/'];
        }

        return $rules;
    }

    /**
     * Las propuestas ids de la selección: la de la ruta o las casillas.
     *
     * @return list<int>
     */
    public function proposalIds(): array
    {
        $proposal = $this->route('proposal');

        if ($proposal instanceof EnrollmentProposal) {
            return [$proposal->getKey()];
        }

        return array_values(array_unique(array_map('intval', $this->validated('proposals'))));
    }

    /**
     * Carreras elegidas en las filas: id de carrera por id de propuesta. Las
     * filas sin elección (lista en blanco) no se incluyen.
     *
     * @return array<int, int>
     */
    public function chosenCareers(): array
    {
        $careers = [];

        foreach ((array) $this->validated('careers', []) as $proposalId => $careerId) {
            if (filled($careerId)) {
                $careers[(int) $proposalId] = (int) $careerId;
            }
        }

        return $careers;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proposals.required' => 'Seleccione al menos una propuesta.',
            'proposals.array' => 'La selección enviada no es válida.',
            'proposals.*.regex' => 'Hay una propuesta que no es válida.',
            'careers.array' => 'Las carreras enviadas no son válidas.',
            'careers.*.regex' => 'Hay una carrera que no es válida.',
            'enrolled_on.required' => 'Ingrese la fecha de matrícula.',
            'enrolled_on.date_format' => 'Ingrese una fecha de matrícula válida.',
            'enrolled_on.before_or_equal' => 'La fecha de matrícula no puede ser futura.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var AcademicYear $year */
            $year = $this->route('academicYear');
            $keys = array_keys((array) $this->input('careers', []));

            if ($keys !== [] && ($keys !== array_filter($keys, fn ($key): bool => preg_match('/^[0-9]{1,18}$/', (string) $key) === 1)
                || EnrollmentProposal::query()->whereIn('id', $keys)->whereHas('sourceEnrollment', fn ($query) => $query->where('academic_year_id', $year->getKey()))->count() !== count($keys))) {
                $validator->errors()->add('careers', 'Hay carreras de propuestas que no pertenecen a este año.');
            }

            if ($this->route('proposal') !== null || $validator->errors()->isNotEmpty()) {
                return;
            }
            $ids = array_unique(array_map('intval', $this->input('proposals')));
            $found = EnrollmentProposal::query()
                ->whereIn('id', $ids)
                ->whereHas('sourceEnrollment', fn ($query) => $query->where('academic_year_id', $year->getKey()))
                ->count();

            if ($found !== count($ids)) {
                $validator->errors()->add('proposals', 'Hay propuestas que no pertenecen a este año.');
            }
        }];
    }
}
