<?php

namespace App\Http\Controllers;

use App\Enums\ChargeConceptKind;
use App\Models\ChargeConcept;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChargeConceptController extends Controller
{
    private const DUPLICATE_NAME_MESSAGE = 'Ya existe un concepto de cobro con este nombre.';

    public function index(): View
    {
        return view('charge-concepts.index', [
            'chargeConcepts' => ChargeConcept::query()->orderBy('name')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('charge-concepts.create', ['kinds' => ChargeConceptKind::cases()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request, null);

        try {
            ChargeConcept::create([
                'name' => $data['name'],
                'kind' => $data['kind'],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateError($data['name'], $data['kind']);
        }

        return $this->backToIndex('creado');
    }

    public function edit(ChargeConcept $chargeConcept): View
    {
        return view('charge-concepts.edit', ['chargeConcept' => $chargeConcept]);
    }

    public function update(Request $request, ChargeConcept $chargeConcept): RedirectResponse
    {
        $data = $this->validatedData($request, $chargeConcept);

        try {
            $chargeConcept->update(['name' => $data['name']]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => self::DUPLICATE_NAME_MESSAGE]);
        }

        return $this->backToIndex('actualizado');
    }

    public function deactivate(ChargeConcept $chargeConcept): RedirectResponse
    {
        $chargeConcept->update(['is_active' => false]);

        return $this->backToIndex('desactivado');
    }

    public function activate(ChargeConcept $chargeConcept): RedirectResponse
    {
        $chargeConcept->update(['is_active' => true]);

        return $this->backToIndex('reactivado');
    }

    /**
     * Al editar solo se valida el nombre: el tipo no puede cambiarse y
     * cualquier valor enviado para él se descarta.
     *
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?ChargeConcept $current): array
    {
        $name = $request->input('name');

        if (is_string($name)) {
            $request->merge(['name' => trim(preg_replace('/\s+/u', ' ', $name) ?? $name)]);
        }

        $rules = [
            'name' => ['required', 'bail', 'string', 'max:100', Rule::unique('charge_concepts', 'name')->ignore($current)],
        ];
        $messages = [
            'name.required' => 'El nombre es obligatorio.',
            'name.string' => 'El nombre debe ser texto.',
            'name.max' => 'El nombre no puede superar los 100 caracteres.',
            'name.unique' => self::DUPLICATE_NAME_MESSAGE,
        ];

        if ($current === null) {
            $rules['kind'] = [
                'required',
                'bail',
                'string',
                Rule::in(array_column(ChargeConceptKind::cases(), 'value')),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (ChargeConceptKind::from($value)->isUnique() && ChargeConcept::query()->where('kind', $value)->exists()) {
                        $fail("Ya existe un concepto de tipo {$value}.");
                    }
                },
            ];
            $messages += [
                'kind.required' => 'Seleccione el tipo de concepto.',
                'kind.string' => 'Seleccione un tipo de concepto válido.',
                'kind.in' => 'Seleccione un tipo de concepto válido.',
            ];
        }

        return $request->validate($rules, $messages);
    }

    /**
     * Si otra petición simultánea guardó el mismo nombre o el mismo tipo único
     * después de validar, la base de datos lo rechaza; se vuelve a consultar
     * para informar cuál de los dos falló como error de validación.
     */
    private function duplicateError(string $name, string $kind): ValidationException
    {
        if (ChargeConcept::query()->where('name', $name)->exists()) {
            return ValidationException::withMessages(['name' => self::DUPLICATE_NAME_MESSAGE]);
        }

        return ValidationException::withMessages(['kind' => "Ya existe un concepto de tipo {$kind}."]);
    }

    /**
     * @param  string  $action  Participio: creado, actualizado, desactivado, reactivado.
     */
    private function backToIndex(string $action): RedirectResponse
    {
        return redirect()->route('charge-concepts.index')->with('status', 'Concepto de cobro '.$action.' correctamente.');
    }
}
