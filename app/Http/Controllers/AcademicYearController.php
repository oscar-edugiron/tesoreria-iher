<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AcademicYearController extends Controller
{
    private const DUPLICATE_MESSAGE = 'Ya existe un año académico con este año.';

    public function index(): View
    {
        return view('academic-years.index', [
            'academicYears' => AcademicYear::query()->orderByDesc('year')->get(),
        ]);
    }

    public function create(): View
    {
        return view('academic-years.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request, null);

        $this->saveRejectingDuplicateYear(fn (): AcademicYear => AcademicYear::create($data));

        return $this->backToIndex('creado');
    }

    public function edit(AcademicYear $academicYear): View
    {
        return view('academic-years.edit', ['academicYear' => $academicYear]);
    }

    public function update(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $data = $this->validatedData($request, $academicYear);

        if ((int) $data['year'] !== $academicYear->year && $academicYear->enrollments()->exists()) {
            throw ValidationException::withMessages(['year' => 'No se puede cambiar un año que ya tiene matrículas. Desactívelo y cree otro año.']);
        }

        $this->saveRejectingDuplicateYear(fn (): bool => $academicYear->update($data));

        return $this->backToIndex('actualizado');
    }

    public function deactivate(AcademicYear $academicYear): RedirectResponse
    {
        $academicYear->update(['is_active' => false]);

        return $this->backToIndex('desactivado');
    }

    public function activate(AcademicYear $academicYear): RedirectResponse
    {
        $academicYear->update(['is_active' => true]);

        return $this->backToIndex('reactivado');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?AcademicYear $current): array
    {
        $year = $request->input('year');

        if (is_string($year)) {
            $request->merge(['year' => trim($year)]);
        }

        return $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100', Rule::unique('academic_years', 'year')->ignore($current)],
        ], [
            'year.required' => 'El año es obligatorio.',
            'year.integer' => 'El año debe ser un número entero.',
            'year.min' => 'El año no puede ser anterior a 2000.',
            'year.max' => 'El año no puede ser posterior a 2100.',
            'year.unique' => self::DUPLICATE_MESSAGE,
        ]);
    }

    /**
     * Si otra petición simultánea guardó el mismo año después de validar, la
     * restricción única de la base de datos lo rechaza; se informa como error
     * de validación en vez de un error del servidor.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $save
     * @return TResult
     *
     * @throws ValidationException
     */
    private function saveRejectingDuplicateYear(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['year' => self::DUPLICATE_MESSAGE]);
        }
    }

    /**
     * @param  string  $action  Participio: creado, actualizado, desactivado, reactivado.
     */
    private function backToIndex(string $action): RedirectResponse
    {
        return redirect()->route('academic-years.index')->with('status', 'Año académico '.$action.' correctamente.');
    }
}
