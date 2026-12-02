<?php

namespace App\Http\Requests;

use App\Enums\AcademicResult;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Services\AcademicYearClosing;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Lote de resultados académicos de un año. El permiso lo comprueba el
 * middleware de la ruta; el cierre del año se vuelve a comprobar bajo
 * bloqueo en `AcademicYearClosing::recordResults()`.
 */
class SaveAcademicResultsRequest extends FormRequest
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
        return [
            'results' => ['required', 'array'],
            'results.*' => ['array'],
            'results.*.result' => ['nullable', Rule::enum(AcademicResult::class)],
            'results.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'results.required' => 'No hay resultados para guardar.',
            'results.array' => 'Los resultados enviados no son válidos.',
            'results.*.array' => 'Los resultados enviados no son válidos.',
            'results.*.result.enum' => 'El resultado debe ser Aprobado, Reprobado o Pendiente.',
            'results.*.notes.string' => 'La observación debe ser texto.',
            'results.*.notes.max' => 'La observación no puede superar los 255 caracteres.',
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

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $results = $this->input('results');
            $rowCount = $this->input('row_count');

            if (! is_string($rowCount) && ! is_int($rowCount) || ! preg_match('/^[0-9]{1,9}$/', (string) $rowCount) || (int) $rowCount !== count($results)) {
                $validator->errors()->add('results', 'No se recibieron todos los resultados del formulario. Vuelva a intentarlo con menos filas.');

                return;
            }

            $ids = [];

            foreach (array_keys($results) as $key) {
                if (! preg_match('/^[0-9]{1,18}$/', (string) $key)) {
                    $validator->errors()->add('results', 'Hay una matrícula que no es válida.');

                    return;
                }

                $ids[] = (int) $key;
            }

            $enrollments = Enrollment::query()
                ->with('student')
                ->where('academic_year_id', $year->getKey())
                ->whereIn('id', $ids)
                ->get()
                ->keyBy('id');

            foreach ($results as $id => $row) {
                $enrollment = $enrollments->get((int) $id);

                if ($enrollment === null || ! $enrollment->isEnrolled()) {
                    $validator->errors()->add('results', 'La matrícula '.$id.' no pertenece a este año o no está matriculada.');

                    continue;
                }

                if (blank($row['result'] ?? null) && filled($row['notes'] ?? null)) {
                    $validator->errors()->add("results.{$id}.notes", 'Seleccione un resultado para '.$enrollment->student->last_names.', '.$enrollment->student->first_names.' antes de escribir una observación.');
                }
            }
        }];
    }
}
