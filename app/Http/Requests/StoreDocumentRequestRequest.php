<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\Receipt;
use App\Models\Student;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Datos de una solicitud de documento con su cobro. El permiso lo comprueba el
 * middleware de la ruta. Se elige una persona existente (`student_id`) o se
 * dan los datos de una nueva; el precio nunca viene del formulario y que el
 * concepto se pueda cobrar lo comprueba DocumentRequestRegistrar con el
 * concepto bloqueado.
 */
class StoreDocumentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        foreach (['first_names', 'last_names'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = trim(preg_replace('/\s+/u', ' ', $this->input($field)) ?? $this->input($field));
            }
        }

        foreach (['dni', 'payer_dni'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                if (trim($value) === '') {
                    $data[$field] = null;
                } elseif (preg_match('/^[\d\s-]+$/', $value) === 1) {
                    $data[$field] = Student::normalizeDni($value);
                }
            }
        }

        foreach (['student_id', 'phone', 'declared_year', 'declared_grade', 'declared_career', 'notes', 'payer_name', 'payment_reference'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $data[$field] = $value === '' ? null : $value;
            }
        }

        if (is_string($this->input('submission_token'))) {
            $data['submission_token'] = strtolower(trim($this->input('submission_token')));
        }

        $this->merge($data);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $newPerson = ! $this->filled('student_id');

        return [
            'student_id' => ['nullable', 'bail', 'integer', 'min:1', 'max:999999999999999999', 'exists:students,id'],
            'first_names' => [$newPerson ? 'required' : 'nullable', 'string', 'max:100'],
            'last_names' => [$newPerson ? 'required' : 'nullable', 'string', 'max:100'],
            'dni' => ['nullable', 'bail', 'string', 'regex:/^\d+$/', 'digits:13', $this->isResubmission() ? Rule::unique('students', 'dni')->whereNull('id') : Rule::unique('students', 'dni')],
            'phone' => ['nullable', 'string', 'max:20'],
            'confirm_different' => ['nullable', 'boolean'],
            'deliver_now' => ['nullable', 'boolean'],
            'charge_concept_id' => ['required', 'bail', 'integer', 'min:1', 'max:999999999999999999', 'exists:charge_concepts,id'],
            'declared_year' => ['nullable', 'integer', 'between:1950,'.now()->year],
            'declared_grade' => ['nullable', 'string', 'max:100'],
            'declared_career' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payer_name' => ['nullable', 'string', 'max:255'],
            'payer_dni' => ['nullable', 'bail', 'string', 'regex:/^\d+$/', 'digits:13'],
            'payment_method' => ['required', 'bail', Rule::enum(PaymentMethod::class)],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'submission_token' => ['required', 'bail', 'uuid'],
        ];
    }

    /**
     * Si ya hay otra persona con los mismos nombres y apellidos, crear una
     * nueva exige confirmar que es diferente; un DNI repetido nunca.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('deliver_now') && ! $this->user()?->can('document-requests.verify')) {
                    $validator->errors()->add('deliver_now', 'No tiene permiso para verificar y entregar solicitudes.');
                }
            },
            function (Validator $validator): void {
                if ($this->filled('student_id') || $this->isResubmission() || $validator->errors()->hasAny(['first_names', 'last_names', 'student_id'])) {
                    return;
                }

                if ($this->boolean('confirm_different')) {
                    return;
                }

                if (self::samePersonsFor($this->string('first_names')->toString(), $this->string('last_names')->toString())->isNotEmpty()) {
                    $validator->errors()->add('confirm_different', 'Ya existe una persona con los mismos nombres y apellidos. Marque «Es una persona diferente» para registrarla como nueva, o elija a la existente.');
                }
            },
        ];
    }

    /**
     * Un reenvío del mismo formulario (doble clic): el token ya tiene recibo y
     * DocumentRequestRegistrar devuelve lo emitido. Por eso no se vuelve a
     * validar la persona, que ya existe gracias al primer envío.
     */
    private function isResubmission(): bool
    {
        $token = $this->input('submission_token');

        return is_string($token) && Receipt::query()->where('submission_token', $token)->exists();
    }

    /**
     * Personas registradas con los mismos nombres y apellidos.
     *
     * @return Collection<int, Student>
     */
    public static function samePersonsFor(string $firstNames, string $lastNames): Collection
    {
        if ($firstNames === '' || $lastNames === '') {
            return collect();
        }

        return Student::query()
            ->where('first_names', $firstNames)
            ->where('last_names', $lastNames)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'student_id.integer' => 'Elija una persona válida.',
            'student_id.min' => 'Elija una persona válida.',
            'student_id.max' => 'Elija una persona válida.',
            'student_id.exists' => 'La persona elegida ya no existe.',
            'first_names.required' => 'Los nombres son obligatorios.',
            'first_names.string' => 'Los nombres deben ser texto.',
            'first_names.max' => 'Los nombres no pueden superar los 100 caracteres.',
            'last_names.required' => 'Los apellidos son obligatorios.',
            'last_names.string' => 'Los apellidos deben ser texto.',
            'last_names.max' => 'Los apellidos no pueden superar los 100 caracteres.',
            'dni.string' => 'El DNI debe ser texto.',
            'dni.regex' => 'El DNI solo puede contener números y guiones.',
            'dni.digits' => 'El DNI debe tener exactamente 13 dígitos.',
            'dni.unique' => 'Ya existe una persona registrada con este DNI. Búsquela y elíjala.',
            'phone.string' => 'El teléfono debe ser texto.',
            'phone.max' => 'El teléfono no puede superar los 20 caracteres.',
            'confirm_different.boolean' => 'La confirmación no es válida.',
            'deliver_now.boolean' => 'La casilla de entrega no es válida.',
            'charge_concept_id.required' => 'Seleccione el tipo de documento.',
            'charge_concept_id.integer' => 'Seleccione un tipo de documento válido.',
            'charge_concept_id.min' => 'Seleccione un tipo de documento válido.',
            'charge_concept_id.max' => 'Seleccione un tipo de documento válido.',
            'charge_concept_id.exists' => 'Seleccione un tipo de documento válido.',
            'declared_year.integer' => 'El año declarado debe ser un número.',
            'declared_year.between' => 'El año declarado debe estar entre 1950 y '.now()->year.'.',
            'declared_grade.string' => 'El grado declarado debe ser texto.',
            'declared_grade.max' => 'El grado declarado no puede superar los 100 caracteres.',
            'declared_career.string' => 'La carrera declarada debe ser texto.',
            'declared_career.max' => 'La carrera declarada no puede superar los 150 caracteres.',
            'notes.string' => 'Las observaciones deben ser texto.',
            'notes.max' => 'Las observaciones no pueden superar los 500 caracteres.',
            'payer_name.string' => 'El nombre del pagador debe ser texto.',
            'payer_name.max' => 'El nombre del pagador no puede superar los 255 caracteres.',
            'payer_dni.string' => 'El DNI del pagador debe ser texto.',
            'payer_dni.regex' => 'El DNI del pagador solo puede contener números y guiones.',
            'payer_dni.digits' => 'El DNI del pagador debe tener exactamente 13 dígitos.',
            'payment_method.required' => 'Seleccione la forma de pago.',
            'payment_method.enum' => 'Seleccione una forma de pago válida.',
            'payment_reference.string' => 'La referencia debe ser texto.',
            'payment_reference.max' => 'La referencia no puede superar los 100 caracteres.',
            'submission_token.required' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
            'submission_token.uuid' => 'El formulario no es válido. Vuelva a cargarlo e intente de nuevo.',
        ];
    }
}
