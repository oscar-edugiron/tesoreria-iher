<?php

namespace App\Http\Controllers;

use App\Enums\ChargeConceptKind;
use App\Enums\ChargeConceptPublicUse;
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
        return view('charge-concepts.create', ['kinds' => ChargeConceptKind::cases(), 'publicUses' => ChargeConceptPublicUse::cases()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request, null);

        try {
            ChargeConcept::create([
                'name' => $data['name'],
                'kind' => $data['kind'],
                'public_price' => $this->publicPrice($data),
                'public_use' => $this->publicUse($data),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateError($data['name'], $data['kind']);
        }

        return $this->backToIndex('creado');
    }

    public function edit(ChargeConcept $chargeConcept): View
    {
        return view('charge-concepts.edit', ['chargeConcept' => $chargeConcept, 'publicUses' => ChargeConceptPublicUse::cases()]);
    }

    public function update(Request $request, ChargeConcept $chargeConcept): RedirectResponse
    {
        $data = $this->validatedData($request, $chargeConcept);

        try {
            $attributes = ['name' => $data['name']];

            // Si el formulario no trae el precio no se toca; vacío lo quita y
            // con él se quita el uso.
            if (array_key_exists('public_price', $data)) {
                $attributes['public_price'] = $this->publicPrice($data);
                $attributes['public_use'] = $this->publicUse($data);
            }

            $chargeConcept->update($attributes);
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

        $rules['public_price'] = [
            'nullable',
            'bail',
            'numeric',
            'decimal:0,2',
            'min:0.01',
            'max:99999999.99',
            function (string $attribute, mixed $value, Closure $fail) use ($request, $current): void {
                $kind = $current?->kind->value ?? $request->input('kind');

                if ($value !== null && $kind !== ChargeConceptKind::Other->value) {
                    $fail('Solo los conceptos de tipo Otro tienen precio de venta al público.');
                }
            },
        ];
        // El uso va siempre junto al precio: obligatorio con precio y prohibido sin él.
        $rules['public_use'] = filled($request->input('public_price'))
            ? ['required', 'string', Rule::in(array_column(ChargeConceptPublicUse::cases(), 'value'))]
            : ['prohibited'];
        $messages += [
            'public_use.required' => 'Seleccione dónde se cobra el concepto.',
            'public_use.string' => 'Seleccione un uso válido.',
            'public_use.in' => 'Seleccione un uso válido.',
            'public_use.prohibited' => 'Quite el uso: solo se indica cuando el concepto tiene precio de venta al público.',
            'public_price.numeric' => 'El precio de venta al público debe ser un número.',
            'public_price.decimal' => 'El precio de venta al público debe tener como máximo 2 decimales.',
            'public_price.min' => 'El precio de venta al público debe ser mayor que cero.',
            'public_price.max' => 'El precio de venta al público es demasiado grande.',
        ];

        return $request->validate($rules, $messages);
    }

    /**
     * El precio validado como cadena con dos decimales, o null si se quita.
     *
     * @param  array<string, mixed>  $data
     */
    private function publicPrice(array $data): ?string
    {
        $price = $data['public_price'] ?? null;

        return $price === null ? null : bcadd((string) $price, '0', 2);
    }

    /**
     * El uso validado, o null si no hay precio.
     *
     * @param  array<string, mixed>  $data
     */
    private function publicUse(array $data): ?string
    {
        return $this->publicPrice($data) === null ? null : ($data['public_use'] ?? null);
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
