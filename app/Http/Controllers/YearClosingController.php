<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApprovePendingResultsRequest;
use App\Http\Requests\ReopenResultsRequest;
use App\Http\Requests\SaveAcademicResultsRequest;
use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\Section;
use App\Services\AcademicYearClosing;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Cierre académico de un año: registro de resultados, resumen y cierre o
 * reapertura de los resultados. Las propuestas de matrícula del año siguiente
 * las atiende EnrollmentTransitionController.
 */
class YearClosingController extends Controller
{
    public function __construct(private readonly AcademicYearClosing $closing) {}

    public function index(): View
    {
        return view('year-closing.index', ['years' => $this->closing->years()]);
    }

    public function results(Request $request, AcademicYear $academicYear): View
    {
        $gradeId = $this->idFrom($request, 'grade_id');
        $sectionId = $this->idFrom($request, 'section_id');
        $closed = $academicYear->resultsAreClosed();

        return view('year-closing.results', [
            'year' => $academicYear,
            'steps' => $this->closing->stepsFor($academicYear),
            'totals' => $this->closing->summary($academicYear)['totals'],
            'enrollments' => $enrollments = $this->closing->enrollments($academicYear, $gradeId, $sectionId),
            'careerWarnings' => $this->closing->careerWarnings($enrollments->getCollection()),
            'grades' => Grade::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'sections' => Section::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['grade' => $gradeId, 'section' => $sectionId],
            'closed' => $closed,
            'pendingInFilter' => ! $closed ? $this->closing->pendingCountFor($academicYear, $gradeId, $sectionId) : null,
            'filterGrade' => $gradeId !== null ? Grade::query()->find($gradeId, ['id', 'name']) : null,
            'filterSection' => $sectionId !== null ? Section::query()->find($sectionId, ['id', 'name']) : null,
        ]);
    }

    public function updateResults(SaveAcademicResultsRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $saved = $this->closing->recordResults($academicYear, $request->validated('results'), $request->user());

        return redirect()
            ->route('year-closing.results', array_filter([
                'academicYear' => $academicYear,
                'grade_id' => $this->idFrom($request, 'grade_id'),
                'section_id' => $this->idFrom($request, 'section_id'),
                'page' => $this->idFrom($request, 'page'),
            ]))
            ->with('status', $saved === 1 ? 'Se guardó 1 resultado.' : "Se guardaron {$saved} resultados.");
    }

    public function approvePending(ApprovePendingResultsRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $gradeId = $request->validated('grade_id') !== null ? (int) $request->validated('grade_id') : null;
        $sectionId = $request->validated('section_id') !== null ? (int) $request->validated('section_id') : null;
        $updated = $this->closing->approvePending($academicYear, $gradeId, $sectionId, $request->user());

        return redirect()
            ->route('year-closing.results', array_filter([
                'academicYear' => $academicYear,
                'grade_id' => $gradeId,
                'section_id' => $sectionId,
            ]))
            ->with('status', $updated === 1 ? 'Se marcó 1 estudiante como aprobado.' : "Se marcaron {$updated} estudiantes como aprobados.");
    }

    public function summary(AcademicYear $academicYear): View
    {
        return view('year-closing.summary', ['year' => $academicYear, 'steps' => $this->closing->stepsFor($academicYear)] + $this->closing->summary($academicYear));
    }

    public function closeForm(AcademicYear $academicYear): View|RedirectResponse
    {
        if ($academicYear->resultsAreClosed()) {
            return redirect()->route('year-closing.index')->withErrors(['year' => AcademicYearClosing::CLOSED_MESSAGE]);
        }

        return view('year-closing.close', ['year' => $academicYear, 'pending' => $this->closing->pendingCount($academicYear)]);
    }

    public function close(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $pending = $this->closing->close($academicYear, $request->user());

        return redirect()
            ->route('year-closing.index')
            ->with('status', "Resultados del año {$academicYear->year} cerrados."
                .($pending > 0 ? ($pending === 1 ? ' Quedó 1 matrícula sin resultado.' : " Quedaron {$pending} matrículas sin resultado.") : ''));
    }

    public function reopenForm(AcademicYear $academicYear): View|RedirectResponse
    {
        if (! $academicYear->resultsAreClosed()) {
            return redirect()->route('year-closing.index')->withErrors(['year' => 'Los resultados de este año no están cerrados.']);
        }

        return view('year-closing.reopen', ['year' => $academicYear]);
    }

    public function reopen(ReopenResultsRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $this->closing->reopen($academicYear, $request->validated('reason'), $request->user());

        return redirect()->route('year-closing.index')->with('status', "Resultados del año {$academicYear->year} reabiertos.");
    }

    public function createNextYear(AcademicYear $academicYear): RedirectResponse
    {
        $next = $academicYear->year + 1;

        if ($next > 2100) {
            return redirect()->route('year-closing.index')->withErrors(['year' => 'El año no puede ser posterior a 2100.']);
        }

        $existing = AcademicYear::query()->where('year', $next)->exists();

        if (! $existing) {
            try {
                AcademicYear::create(['year' => $next, 'is_active' => true]);
            } catch (UniqueConstraintViolationException) {
                $existing = true;
            }
        }

        return redirect()
            ->route('year-closing.index')
            ->with('status', $existing ? "El año {$next} ya existe." : "Año {$next} creado. Aún no tiene tarifas: configúrelas antes de generar cargos.");
    }

    private function idFrom(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^[0-9]{1,18}$/', $value) ? (int) $value : null;
    }
}
