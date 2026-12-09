<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubsedeRequest;
use App\Models\Subsede;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de subsedes: listado, alta, edición, activación y desactivación.
 * El permiso `subsedes.manage` lo comprueba el middleware de cada ruta.
 */
class SubsedeController extends Controller
{
    public function index(): View
    {
        return view('subsedes.index', [
            'subsedes' => Subsede::query()->orderBy('name')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('subsedes.create');
    }

    public function store(SubsedeRequest $request): RedirectResponse
    {
        $this->saveRejectingDuplicateName(fn () => Subsede::create($request->validated()));

        return $this->backToIndex('Subsede creada correctamente.');
    }

    public function edit(Subsede $subsede): View
    {
        return view('subsedes.edit', ['subsede' => $subsede]);
    }

    public function update(SubsedeRequest $request, Subsede $subsede): RedirectResponse
    {
        $this->saveRejectingDuplicateName(fn () => $subsede->update($request->validated()));

        return $this->backToIndex('Subsede actualizada correctamente.');
    }

    public function deactivate(Subsede $subsede): RedirectResponse
    {
        $subsede->update(['is_active' => false]);

        return $this->backToIndex('Subsede desactivada correctamente.');
    }

    public function activate(Subsede $subsede): RedirectResponse
    {
        $subsede->update(['is_active' => true]);

        return $this->backToIndex('Subsede reactivada correctamente.');
    }

    /**
     * Si otra petición simultánea guardó el mismo nombre después de validar, la
     * restricción única de la base de datos lo rechaza; se informa como error
     * de validación en vez de un error del servidor.
     *
     * @throws ValidationException
     */
    private function saveRejectingDuplicateName(callable $save): void
    {
        try {
            $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Ya existe una subsede con este nombre.']);
        }
    }

    private function backToIndex(string $message): RedirectResponse
    {
        return redirect()->route('subsedes.index')->with('status', $message);
    }
}
