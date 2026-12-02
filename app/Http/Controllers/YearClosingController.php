<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveAcademicResultsRequest;
use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\Section;
use App\Services\AcademicYearClosing;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Cierre académico de un año: registro de resultados y resumen. Las
 * propuestas de matrícula del año siguiente y el cierre de resultados se
 * añaden en otras etapas.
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

        return view('year-closing.results', [
            'year' => $academicYear,
            'enrollments' => $this->closing->enrollments($academicYear, $gradeId, $sectionId),
            'grades' => Grade::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'sections' => Section::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['grade' => $gradeId, 'section' => $sectionId],
            'closed' => $academicYear->resultsAreClosed(),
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
            ]))
            ->with('status', $saved === 1 ? 'Se guardó 1 resultado.' : "Se guardaron {$saved} resultados.");
    }

    public function summary(AcademicYear $academicYear): View
    {
        return view('year-closing.summary', ['year' => $academicYear] + $this->closing->summary($academicYear));
    }

    private function idFrom(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^[0-9]{1,18}$/', $value) ? (int) $value : null;
    }
}
