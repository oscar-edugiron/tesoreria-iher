<?php

namespace App\Http\Controllers;

use App\Enums\ProposalDecision;
use App\Enums\ProposalStatus;
use App\Http\Requests\ConfirmAllEnrollmentProposalsRequest;
use App\Http\Requests\ConfirmEnrollmentProposalsRequest;
use App\Http\Requests\PrepareEnrollmentProposalsRequest;
use App\Http\Requests\StoreEnrollmentProposalRequest;
use App\Http\Requests\UpdateEnrollmentProposalRequest;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Enrollment;
use App\Models\EnrollmentProposal;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use App\Services\AcademicYearClosing;
use App\Services\EnrollmentTransition;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Propuestas de matrícula del año siguiente: preparar, revisar, corregir y
 * confirmar. Las rutas de preparar, corregir y descartar exigen
 * `enrollment-transition.prepare` y las de confirmar `enrollment-transition.confirm`.
 * El listado lo ven quienes tengan cualquiera de los dos permisos: se
 * comprueba aquí porque el middleware `can:` solo admite un permiso.
 */
class EnrollmentTransitionController extends Controller
{
    private const LIST_PERMISSIONS = ['enrollment-transition.prepare', 'enrollment-transition.confirm'];

    public function __construct(private readonly EnrollmentTransition $transition, private readonly AcademicYearClosing $closing) {}

    public function prepareForm(Request $request, AcademicYear $academicYear): View
    {
        $targets = $this->transition->targetYears($academicYear);
        $targetId = $this->idFrom($request, 'target');
        $target = $targetId === null ? null : $targets->firstWhere('id', $targetId);

        return view('year-closing.prepare', [
            'year' => $academicYear,
            'targets' => $targets,
            'target' => $target,
            'preview' => $target === null ? null : $this->transition->preview($academicYear, $target),
        ]);
    }

    public function prepare(PrepareEnrollmentProposalsRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $target = AcademicYear::query()->findOrFail($request->validated('target_academic_year_id'));
        $counts = $this->transition->prepare($academicYear, $target, $request->user());

        return redirect()
            ->route('year-closing.proposals', $academicYear)
            ->with('status', $counts['created'] === 1 ? 'Se generó 1 prematrícula.' : "Se generaron {$counts['created']} prematrículas.")
            ->with('prepare_result', $counts + ['target' => $target->year]);
    }

    public function proposals(Request $request, AcademicYear $academicYear): View
    {
        abort_unless($request->user()->canAny(self::LIST_PERMISSIONS), 403);

        $gradeId = $this->idFrom($request, 'grade_id');
        $withoutProposal = $request->query('vista') === 'sin-propuesta';
        $status = ProposalStatus::tryFrom((string) $request->query('status'));
        $decision = ProposalDecision::tryFrom((string) $request->query('decision'));
        $showSummary = ! $withoutProposal && $gradeId === null && $status === null && $decision === null;
        $proposals = $withoutProposal || $showSummary
            ? null
            : $this->transition->proposals($academicYear, ['grade' => $gradeId, 'status' => $status?->value, 'decision' => $decision?->value]);

        return view('year-closing.proposals', [
            'year' => $academicYear,
            'steps' => $this->closing->stepsFor($academicYear),
            'proposals' => $proposals,
            'balances' => $proposals === null ? [] : $this->transition->previousBalances($proposals->getCollection()),
            'careerWarnings' => $proposals === null ? [] : $this->transition->careerWarnings($proposals->getCollection()),
            'unproposed' => $withoutProposal ? $this->transition->enrollmentsWithoutProposal($academicYear, $gradeId) : collect(),
            'withoutProposal' => $withoutProposal,
            'showSummary' => $showSummary,
            'gradeSummary' => $this->transition->gradeSummary($academicYear),
            'grades' => Grade::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'filters' => ['grade' => $gradeId, 'status' => $status?->value, 'decision' => $decision?->value],
            'statuses' => ProposalStatus::cases(),
            'decisions' => ProposalDecision::cases(),
            'targets' => $this->transition->targetYears($academicYear),
            'today' => now()->toDateString(),
            'suggestedDate' => $proposals === null ? $this->defaultEnrollmentDate($academicYear) : $this->transition->suggestedEnrollmentDate($proposals->getCollection()),
        ]);
    }

    public function createForm(Request $request, AcademicYear $academicYear): View|RedirectResponse
    {
        $enrollment = Enrollment::query()
            ->with(['student', 'grade', 'career', 'shift', 'section'])
            ->where('academic_year_id', $academicYear->getKey())
            ->find($this->idFrom($request, 'enrollment_id'));

        if ($enrollment === null || EnrollmentProposal::query()->where('source_enrollment_id', $enrollment->getKey())->exists()) {
            return redirect()
                ->route('year-closing.proposals', ['academicYear' => $academicYear, 'vista' => 'sin-propuesta'])
                ->withErrors(['enrollment' => 'Seleccione una matrícula de este año que no tenga propuesta.']);
        }

        $targets = $this->transition->targetYears($academicYear);

        return view('year-closing.proposal-form', [
            'year' => $academicYear,
            'proposal' => null,
            'enrollment' => $enrollment,
            'targets' => $targets,
            'selectedTarget' => $this->idFrom($request, 'target') ?? $targets->first()?->id,
            'defaults' => ['decision' => 'Matricular', 'grade_id' => $enrollment->grade_id, 'career_id' => $enrollment->career_id, 'shift_id' => $enrollment->shift_id, 'section_id' => $enrollment->section_id, 'notes' => null],
            'decisions' => ProposalDecision::cases(),
        ] + $this->options(null));
    }

    public function store(StoreEnrollmentProposalRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $enrollment = Enrollment::query()->findOrFail($request->validated('source_enrollment_id'));
        $target = AcademicYear::query()->findOrFail($request->validated('target_academic_year_id'));

        $this->transition->createManual($enrollment, $target, $request->safe()->only(['decision', 'grade_id', 'career_id', 'shift_id', 'section_id', 'notes']), $request->user());

        return redirect()->route('year-closing.proposals', $academicYear)->with('status', 'Prematrícula creada correctamente.');
    }

    public function edit(AcademicYear $academicYear, EnrollmentProposal $proposal): View|RedirectResponse
    {
        $this->ensureBelongsTo($academicYear, $proposal);

        if (! $proposal->isProposed()) {
            return redirect()
                ->route('year-closing.proposals', $academicYear)
                ->withErrors(['proposal' => 'Solo se puede editar una prematrícula pendiente.']);
        }

        $proposal->load(['student', 'sourceEnrollment.grade', 'targetAcademicYear']);

        return view('year-closing.proposal-form', [
            'year' => $academicYear,
            'proposal' => $proposal,
            'enrollment' => $proposal->sourceEnrollment,
            'targets' => collect(),
            'selectedTarget' => $proposal->target_academic_year_id,
            'defaults' => ['decision' => $proposal->decision->value, 'grade_id' => $proposal->grade_id, 'career_id' => $proposal->career_id, 'shift_id' => $proposal->shift_id, 'section_id' => $proposal->section_id, 'notes' => $proposal->notes],
            'decisions' => ProposalDecision::cases(),
        ] + $this->options($proposal));
    }

    public function update(UpdateEnrollmentProposalRequest $request, AcademicYear $academicYear, EnrollmentProposal $proposal): RedirectResponse
    {
        $this->ensureBelongsTo($academicYear, $proposal);
        $this->transition->update($proposal, $request->safe()->only(['decision', 'grade_id', 'career_id', 'shift_id', 'section_id', 'notes']), $request->user());

        return redirect()->route('year-closing.proposals', $academicYear)->with('status', 'Prematrícula actualizada correctamente.');
    }

    public function discard(Request $request, AcademicYear $academicYear, EnrollmentProposal $proposal): RedirectResponse
    {
        $this->ensureBelongsTo($academicYear, $proposal);
        $this->transition->discard($proposal, $request->user());

        return redirect()->route('year-closing.proposals', $academicYear)->with('status', 'La prematrícula quedó como «No continúa».');
    }

    public function restore(Request $request, AcademicYear $academicYear, EnrollmentProposal $proposal): RedirectResponse
    {
        $this->ensureBelongsTo($academicYear, $proposal);
        $this->transition->restore($proposal, $request->user());

        return redirect()->route('year-closing.proposals', $academicYear)->with('status', 'Prematrícula restaurada.');
    }

    public function confirmBatch(ConfirmEnrollmentProposalsRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        return $this->confirmAndRedirect($request, $academicYear);
    }

    public function confirmAll(ConfirmAllEnrollmentProposalsRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $result = $this->transition->confirmAll($academicYear, $request->gradeId(), $request->validated('enrolled_on'), $request->user());

        return $this->redirectWithResult($academicYear, $result, $request->gradeId());
    }

    public function confirmOne(ConfirmEnrollmentProposalsRequest $request, AcademicYear $academicYear, EnrollmentProposal $proposal): RedirectResponse
    {
        $this->ensureBelongsTo($academicYear, $proposal);

        return $this->confirmAndRedirect($request, $academicYear);
    }

    private function confirmAndRedirect(ConfirmEnrollmentProposalsRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $ids = $request->proposalIds();
        $result = $this->transition->confirm($ids, $request->validated('enrolled_on'), $request->user(), $request->chosenCareers());
        $returnGrade = $request->input('return_grade');

        return $this->redirectWithResult($academicYear, $result, is_string($returnGrade) && preg_match('/^[0-9]{1,18}$/', $returnGrade) ? (int) $returnGrade : null);
    }

    /**
     * Vuelve al grado desde el que se confirmó, para seguir revisándolo.
     *
     * @param  array{created: int, linked: int, skipped: int, no_continue: int, failed: list<array{proposal: int, student: string, reason: string}>, warnings: list<string>}  $result
     */
    private function redirectWithResult(AcademicYear $academicYear, array $result, ?int $gradeId = null): RedirectResponse
    {
        $parts = [
            $result['created'].' matrículas creadas',
            $result['linked'].' enlazadas a una matrícula existente',
            $result['no_continue'].' sin continuidad confirmadas',
            $result['skipped'].' ya procesadas',
            count($result['failed']).' con error',
        ];

        return redirect()
            ->route('year-closing.proposals', array_filter(['academicYear' => $academicYear, 'grade_id' => $gradeId]))
            ->with('status', 'Confirmación terminada: '.implode(', ', $parts).'.')
            ->with('transition_result', $result);
    }

    private function defaultEnrollmentDate(AcademicYear $academicYear): string
    {
        $target = $this->transition->targetYears($academicYear)->first();

        return $target === null ? now()->toDateString() : Carbon::create($target->year, 1, 20)->min(now())->toDateString();
    }

    private function ensureBelongsTo(AcademicYear $academicYear, EnrollmentProposal $proposal): void
    {
        abort_unless(
            Enrollment::query()->whereKey($proposal->source_enrollment_id)->where('academic_year_id', $academicYear->getKey())->exists(),
            404,
        );
    }

    private function idFrom(Request $request, string $key): ?int
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^[0-9]{1,18}$/', $value) ? (int) $value : null;
    }

    /**
     * Elementos para los select: solo activos y, al corregir, también los que
     * la propuesta ya tiene asignados aunque estén inactivos.
     *
     * @return array<string, mixed>
     */
    private function options(?EnrollmentProposal $proposal): array
    {
        $usable = fn (string $field): Closure => function (Builder $query) use ($proposal, $field): void {
            $query->where('is_active', true);

            if ($proposal?->getAttribute($field) !== null) {
                $query->orWhere('id', $proposal->getAttribute($field));
            }
        };

        return [
            'grades' => Grade::query()->where($usable('grade_id'))->orderBy('sort_order')->orderBy('name')->get(),
            'careers' => Career::query()->where($usable('career_id'))->with(['grades' => fn ($grades) => $grades->orderBy('sort_order')->orderBy('name')])->orderBy('name')->get(),
            'shifts' => Shift::query()->where($usable('shift_id'))->orderBy('name')->get(),
            'sections' => Section::query()->where($usable('section_id'))->orderBy('name')->get(),
        ];
    }
}
