<?php

namespace App\Http\Requests;

use App\Models\Student;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Reglas comunes para registrar y corregir estudiantes. El permiso lo
 * comprueba el middleware de la ruta.
 */
abstract class StudentRequest extends FormRequest
{
    /**
     * El estudiante que se está corrigiendo, o null al registrar uno nuevo.
     */
    abstract protected function currentStudent(): ?Student;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['first_names', 'last_names'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $normalized[$field] = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
            }
        }

        $dni = $this->input('dni');

        if (is_string($dni)) {
            if (trim($dni) === '') {
                $normalized['dni'] = null;
            } elseif (preg_match('/^[\d\s-]+$/', $dni) === 1) {
                $normalized['dni'] = Student::normalizeDni($dni);
            }
        }

        $this->merge($normalized);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'first_names' => ['required', 'string', 'max:100'],
            'last_names' => ['required', 'string', 'max:100'],
            'dni' => ['nullable', 'bail', 'string', 'regex:/^\d+$/', 'digits:13', Rule::unique('students', 'dni')->ignore($this->currentStudent())],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_names.required' => 'Los nombres son obligatorios.',
            'first_names.string' => 'Los nombres deben ser texto.',
            'first_names.max' => 'Los nombres no pueden superar los 100 caracteres.',
            'last_names.required' => 'Los apellidos son obligatorios.',
            'last_names.string' => 'Los apellidos deben ser texto.',
            'last_names.max' => 'Los apellidos no pueden superar los 100 caracteres.',
            'dni.string' => 'El DNI debe ser texto.',
            'dni.regex' => 'El DNI solo puede contener números y guiones.',
            'dni.digits' => 'El DNI debe tener exactamente 13 dígitos.',
            'dni.unique' => 'Ya existe un estudiante registrado con este DNI.',
            'birth_date.date' => 'Ingrese una fecha de nacimiento válida.',
            'birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'phone.string' => 'El teléfono debe ser texto.',
            'phone.max' => 'El teléfono no puede superar los 20 caracteres.',
            'address.string' => 'La dirección debe ser texto.',
            'address.max' => 'La dirección no puede superar los 255 caracteres.',
        ];
    }

    /**
     * Un posible duplicado exige confirmación explícita; un DNI repetido nunca.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['first_names', 'last_names', 'birth_date'])) {
                    return;
                }

                if ($this->boolean('confirm_duplicate') || ! $this->identityChanged() || ! $this->hasPossibleDuplicate()) {
                    return;
                }

                $validator->errors()->add(
                    'confirm_duplicate',
                    'Ya existe un estudiante con los mismos nombres, apellidos y fecha de nacimiento. Confirme que se trata de otra persona para continuar.'
                );
            },
        ];
    }

    /**
     * Al corregir un registro, solo se vuelve a buscar un posible duplicado si
     * cambiaron los nombres, los apellidos o la fecha de nacimiento.
     */
    private function identityChanged(): bool
    {
        $student = $this->currentStudent();

        if ($student === null) {
            return true;
        }

        return $this->string('first_names')->toString() !== $student->first_names
            || $this->string('last_names')->toString() !== $student->last_names
            || $this->date('birth_date')?->toDateString() !== $student->birth_date?->toDateString();
    }

    private function hasPossibleDuplicate(): bool
    {
        $birthDate = $this->date('birth_date');

        return Student::query()
            ->when($this->currentStudent(), fn ($query, Student $student) => $query->whereKeyNot($student->getKey()))
            ->where('first_names', $this->string('first_names')->toString())
            ->where('last_names', $this->string('last_names')->toString())
            ->when(
                $birthDate === null,
                fn ($query) => $query->whereNull('birth_date'),
                fn ($query) => $query->whereDate('birth_date', $birthDate->toDateString()),
            )
            ->exists();
    }
}
