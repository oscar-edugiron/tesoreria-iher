<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\ChargeConcept;
use App\Models\Fee;
use App\Models\Grade;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use ValueError;

class FeeController extends Controller
{
    private const DUPLICATE_MESSAGE = 'Ya existe una tarifa para este año, grado, carrera y concepto.';

    private const MIN_AMOUNT = '0.01';

    private const MAX_AMOUNT = '99999999.99';

    public function index(Request $request): View
    {
        $data = $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
        ], [
            'academic_year_id.integer' => 'Seleccione un año académico válido.',
            'academic_year_id.exists' => 'Seleccione un año académico válido.',
            'grade_id.integer' => 'Seleccione un grado válido.',
            'grade_id.exists' => 'Seleccione un grado válido.',
        ]);

        $academicYearId = $data['academic_year_id'] ?? null;
        $gradeId = $data['grade_id'] ?? null;

        $fees = Fee::query()
            ->select('fees.*')
            ->join('academic_years', 'academic_years.id', '=', 'fees.academic_year_id')
            ->join('grades', 'grades.id', '=', 'fees.grade_id')
            ->join('charge_concepts', 'charge_concepts.id', '=', 'fees.charge_concept_id')
            ->leftJoin('careers', 'careers.id', '=', 'fees.career_id')
            ->with(['academicYear', 'grade', 'career', 'chargeConcept'])
            ->when($academicYearId !== null, fn ($query) => $query->where('fees.academic_year_id', $academicYearId))
            ->when($gradeId !== null, fn ($query) => $query->where('fees.grade_id', $gradeId))
            ->orderByDesc('academic_years.year')
            ->orderBy('grades.sort_order')
            ->orderBy('grades.name')
            ->orderBy('careers.name')
            ->orderBy('charge_concepts.name')
            ->orderBy('fees.id')
            ->paginate(20)
            ->withQueryString();

        return view('fees.index', [
            'fees' => $fees,
            'academicYears' => AcademicYear::query()->orderByDesc('year')->get(),
            'grades' => Grade::query()->orderBy('sort_order')->orderBy('name')->get(),
            'selectedAcademicYearId' => $academicYearId === null ? null : (int) $academicYearId,
            'selectedGradeId' => $gradeId === null ? null : (int) $gradeId,
        ]);
    }

    public function create(): View
    {
        $academicYears = AcademicYear::query()->active()->orderByDesc('year')->get();
        $grades = Grade::query()->active()->orderBy('sort_order')->orderBy('name')->get();
        $careers = Career::query()->active()->orderBy('name')->get();
        $chargeConcepts = ChargeConcept::query()->active()->orderBy('name')->get();

        $missing = [];

        if ($academicYears->isEmpty()) {
            $missing[] = 'No hay años académicos activos.';
        }

        if ($grades->isEmpty()) {
            $missing[] = 'No hay grados activos.';
        }

        if ($chargeConcepts->isEmpty()) {
            $missing[] = 'No hay conceptos de cobro activos.';
        }

        return view('fees.create', [
            'academicYears' => $academicYears,
            'grades' => $grades,
            'careers' => $careers,
            'chargeConcepts' => $chargeConcepts,
            'missing' => $missing,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'career_id' => is_string($request->input('career_id')) && trim($request->input('career_id')) === '' ? null : $request->input('career_id'),
        ]);

        $data = $request->validate([
            'academic_year_id' => ['required', 'bail', 'integer', $this->activeRecord('academic_years')],
            'grade_id' => ['required', 'bail', 'integer', $this->activeRecord('grades')],
            'career_id' => ['nullable', 'bail', 'integer', $this->activeRecord('careers')],
            'charge_concept_id' => ['required', 'bail', 'integer', $this->activeRecord('charge_concepts')],
            'amount' => $this->amountRules(),
        ], [
            'academic_year_id.required' => 'Seleccione el año académico.',
            'academic_year_id.integer' => 'Seleccione un año académico válido.',
            'academic_year_id.exists' => 'Seleccione un año académico válido.',
            'grade_id.required' => 'Seleccione el grado.',
            'grade_id.integer' => 'Seleccione un grado válido.',
            'grade_id.exists' => 'Seleccione un grado válido.',
            'career_id.integer' => 'Seleccione una carrera válida.',
            'career_id.exists' => 'Seleccione una carrera válida.',
            'charge_concept_id.required' => 'Seleccione el concepto de cobro.',
            'charge_concept_id.integer' => 'Seleccione un concepto de cobro válido.',
            'charge_concept_id.exists' => 'Seleccione un concepto de cobro válido.',
        ] + $this->amountMessages());

        $combination = [
            'academic_year_id' => (int) $data['academic_year_id'],
            'grade_id' => (int) $data['grade_id'],
            'career_id' => isset($data['career_id']) ? (int) $data['career_id'] : null,
            'charge_concept_id' => (int) $data['charge_concept_id'],
        ];

        if (Fee::query()->where($combination)->exists()) {
            throw ValidationException::withMessages(['charge_concept_id' => self::DUPLICATE_MESSAGE]);
        }

        try {
            Fee::create($combination + ['amount' => bcadd((string) $data['amount'], '0', 2)]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['charge_concept_id' => self::DUPLICATE_MESSAGE]);
        }

        return $this->backToIndex('creada');
    }

    public function edit(Fee $fee): View
    {
        $fee->load(['academicYear', 'grade', 'career', 'chargeConcept']);

        return view('fees.edit', ['fee' => $fee]);
    }

    /**
     * Solo se corrige el monto: la combinación año, grado, carrera y concepto
     * no cambia y cualquier otro valor enviado se descarta.
     */
    public function update(Request $request, Fee $fee): RedirectResponse
    {
        $data = $request->validate(['amount' => $this->amountRules()], $this->amountMessages());

        $fee->update(['amount' => bcadd((string) $data['amount'], '0', 2)]);

        return $this->backToIndex('actualizada');
    }

    public function deactivate(Fee $fee): RedirectResponse
    {
        $fee->update(['is_active' => false]);

        return $this->backToIndex('desactivada');
    }

    public function activate(Fee $fee): RedirectResponse
    {
        $fee->update(['is_active' => true]);

        return $this->backToIndex('reactivada');
    }

    /**
     * Debe existir y estar activo.
     */
    private function activeRecord(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('is_active', true);
    }

    /**
     * Los límites se comparan con bcmath sobre la cadena decimal, sin coma
     * flotante.
     *
     * @return list<mixed>
     */
    private function amountRules(): array
    {
        return [
            'required',
            'bail',
            'numeric',
            'decimal:0,2',
            function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    if (bccomp((string) $value, self::MIN_AMOUNT, 2) < 0) {
                        $fail('El monto debe ser mayor que cero.');
                    } elseif (bccomp((string) $value, self::MAX_AMOUNT, 2) > 0) {
                        $fail('El monto no puede superar L 99,999,999.99.');
                    }
                } catch (ValueError) {
                    $fail('El monto debe ser un número.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    private function amountMessages(): array
    {
        return [
            'amount.required' => 'El monto es obligatorio.',
            'amount.numeric' => 'El monto debe ser un número.',
            'amount.decimal' => 'El monto debe tener como máximo 2 decimales.',
        ];
    }

    /**
     * @param  string  $action  Participio femenino: creada, actualizada, desactivada, reactivada.
     */
    private function backToIndex(string $action): RedirectResponse
    {
        return redirect()->route('fees.index')->with('status', 'Tarifa '.$action.' correctamente.');
    }
}
