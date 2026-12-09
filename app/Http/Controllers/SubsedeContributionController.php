<?php

namespace App\Http\Controllers;

use App\Enums\ReceiptStatus;
use App\Enums\SubsedeContributionConcept;
use App\Http\Requests\StoreSubsedeContributionRequest;
use App\Http\Requests\SubsedeContributionListRequest;
use App\Http\Requests\VoidReceiptRequest;
use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Subsede;
use App\Models\SubsedeContribution;
use App\Services\SubsedeContributionRegistrar;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Entregas de dinero de las subsedes: página de inicio del módulo, listado,
 * registro, comprobante imprimible y anulación. Los permisos los comprueba el
 * middleware de cada ruta, salvo la página de inicio, que admite cualquiera de
 * los permisos del módulo.
 */
class SubsedeContributionController extends Controller
{
    private const ALREADY_VOIDED_MESSAGE = 'La entrega ya está anulada.';

    /**
     * Entregas por página del listado.
     */
    public const PAGE_SIZE = 50;

    public function home(Request $request): View
    {
        $user = $request->user();

        abort_unless($user->canAny(['subsedes.manage', 'subsede-contributions.view']), 403);

        return view('subsedes.home', [
            'canContributions' => $user->can('subsede-contributions.view'),
            'canCatalog' => $user->can('subsedes.manage'),
        ]);
    }

    public function index(SubsedeContributionListRequest $request): View
    {
        $contributions = $this->filtered($request)
            ->with('academicYear:id,year')
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();

        return view('subsede-contributions.index', [
            'contributions' => $contributions,
            'totals' => $this->totals($this->filtered($request)),
            'filters' => [
                'subsede' => $request->subsedeId(),
                'year' => $request->academicYearId(),
                'concept' => $request->conceptFilter()?->value ?? '',
                'status' => $request->statusFilter()?->value ?? '',
                'from' => $request->fromDate()?->format('Y-m-d') ?? '',
                'to' => $request->toDate()?->format('Y-m-d') ?? '',
            ],
            'subsedes' => Subsede::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'years' => AcademicYear::query()->orderByDesc('year')->get(['id', 'year']),
            'concepts' => SubsedeContributionConcept::cases(),
            'canCreate' => $request->user()->can('subsede-contributions.create'),
        ]);
    }

    public function create(): View
    {
        return view('subsede-contributions.create', [
            'subsedes' => Subsede::query()->active()->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'years' => AcademicYear::query()->orderByDesc('year')->get(['id', 'year', 'is_active']),
            'concepts' => SubsedeContributionConcept::cases(),
            'months' => Charge::MONTH_NAMES,
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreSubsedeContributionRequest $request, SubsedeContributionRegistrar $registrar): RedirectResponse
    {
        $contribution = $registrar->register(
            $request->subsede(),
            $request->academicYear(),
            $request->concept(),
            $request->months(),
            (int) $request->validated('students_count'),
            $request->amount(),
            $request->validated('delivered_by'),
            $request->validated('notes'),
            $request->validated('submission_token'),
            $request->user(),
        );

        $message = $contribution->wasRecentlyCreated
            ? "Entrega registrada. Comprobante {$contribution->formatted_number}."
            : "Esta entrega ya estaba registrada. Comprobante {$contribution->formatted_number}.";

        return redirect()->route('subsede-contributions.show', $contribution)->with('status', $message);
    }

    public function show(SubsedeContribution $subsedeContribution): View
    {
        return view('subsede-contributions.show', ['contribution' => $subsedeContribution->load('academicYear')]);
    }

    public function voidForm(SubsedeContribution $subsedeContribution): View|RedirectResponse
    {
        if ($subsedeContribution->isVoided()) {
            return redirect()->route('subsede-contributions.show', $subsedeContribution)->withErrors(['contribution' => self::ALREADY_VOIDED_MESSAGE]);
        }

        return view('subsede-contributions.void', ['contribution' => $subsedeContribution->load('academicYear')]);
    }

    public function void(VoidReceiptRequest $request, SubsedeContribution $subsedeContribution): RedirectResponse
    {
        DB::transaction(function () use ($request, $subsedeContribution): void {
            $locked = SubsedeContribution::query()->lockForUpdate()->findOrFail($subsedeContribution->getKey());

            if ($locked->isVoided()) {
                throw ValidationException::withMessages(['contribution' => self::ALREADY_VOIDED_MESSAGE])
                    ->redirectTo(route('subsede-contributions.show', $subsedeContribution));
            }

            $locked->forceFill([
                'status' => ReceiptStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $request->user()->getKey(),
                'voided_by_name' => $request->user()->name,
                'void_reason' => $request->validated('void_reason'),
            ])->save();
        }, 3);

        return redirect()->route('subsede-contributions.show', $subsedeContribution)->with('status', 'Entrega anulada correctamente.');
    }

    /**
     * Entregas que cumplen los filtros, sin orden. Lo comparten el listado y
     * sus totales.
     *
     * @return Builder<SubsedeContribution>
     */
    private function filtered(SubsedeContributionListRequest $request): Builder
    {
        $subsede = $request->subsedeId();
        $year = $request->academicYearId();
        $concept = $request->conceptFilter();
        $status = $request->statusFilter();
        $from = $request->fromDate();
        $to = $request->toDate();

        return SubsedeContribution::query()
            ->when($subsede !== null, fn (Builder $query) => $query->where('subsede_id', $subsede))
            ->when($year !== null, fn (Builder $query) => $query->where('academic_year_id', $year))
            ->when($concept !== null, fn (Builder $query) => $query->where('concept', $concept->value))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status->value))
            ->when($from !== null, fn (Builder $query) => $query->where('received_at', '>=', $from->copy()->startOfDay()))
            ->when($to !== null, fn (Builder $query) => $query->where('received_at', '<=', $to->copy()->endOfDay()));
    }

    /**
     * Cantidad y monto de emitidas y anuladas de todas las entregas filtradas.
     *
     * @param  Builder<SubsedeContribution>  $query
     * @return array{issuedCount: int, issuedTotal: string, voidedCount: int, voidedTotal: string}
     */
    private function totals(Builder $query): array
    {
        $rows = $query->toBase()
            ->selectRaw('status, COUNT(*) as contributions, COALESCE(SUM(amount), 0) as total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $issued = $rows[ReceiptStatus::Issued->value] ?? null;
        $voided = $rows[ReceiptStatus::Voided->value] ?? null;

        return [
            'issuedCount' => (int) ($issued->contributions ?? 0),
            'issuedTotal' => bcadd((string) ($issued->total ?? '0'), '0', 2),
            'voidedCount' => (int) ($voided->contributions ?? 0),
            'voidedTotal' => bcadd((string) ($voided->total ?? '0'), '0', 2),
        ];
    }
}
