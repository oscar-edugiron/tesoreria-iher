<?php

namespace App\Http\Controllers;

use App\Enums\ReceiptStatus;
use App\Http\Requests\ReceiptListRequest;
use App\Http\Requests\VoidReceiptRequest;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use App\Services\FinancialReports;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceiptController extends Controller
{
    private const ALREADY_VOIDED_MESSAGE = 'El recibo ya está anulado.';

    /**
     * Máximo de recibos de la versión imprimible.
     */
    public const PRINT_LIMIT = 2000;

    public function index(ReceiptListRequest $request, FinancialReports $reports): View
    {
        $receipts = $this->filtered($request)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('receipts.index', [
            'receipts' => $receipts,
            'search' => $request->searchTerm(),
            'filters' => $this->filterValues($request),
            'totals' => $this->totals($this->filtered($request)),
            'canExport' => $request->user()->can('reports.export'),
            'canFilterCashier' => $request->canFilterCashier(),
            'cashiers' => $request->canFilterCashier() ? $reports->cashiers() : [],
        ]);
    }

    public function report(ReceiptListRequest $request): View
    {
        $totals = $this->totals($this->filtered($request));
        $receipts = $this->filtered($request)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(self::PRINT_LIMIT)
            ->get();

        $filters = $this->filterValues($request);

        return view('receipts.report-print', [
            'receipts' => $receipts,
            'totals' => $totals,
            'search' => $request->searchTerm(),
            'filters' => $filters + [
                'cashierName' => $filters['cashier'] === null ? null : User::query()->whereKey($filters['cashier'])->value('name'),
                'fromLabel' => $request->fromDate()?->format('d/m/Y'),
                'toLabel' => $request->toDate()?->format('d/m/Y'),
            ],
            'limit' => self::PRINT_LIMIT,
            'truncated' => $totals['issuedCount'] + $totals['voidedCount'] > self::PRINT_LIMIT,
            'generatedAt' => now()->format('d/m/Y H:i'),
            'generatedBy' => $request->user()->name,
        ]);
    }

    public function show(Receipt $receipt): View
    {
        $receipt->load(['payments' => fn ($payments) => $payments->orderBy('id')]);

        return view('receipts.show', ['receipt' => $receipt]);
    }

    public function voidForm(Receipt $receipt): View|RedirectResponse
    {
        if ($receipt->isVoided()) {
            return redirect()->route('receipts.show', $receipt)->withErrors(['receipt' => self::ALREADY_VOIDED_MESSAGE]);
        }

        return view('receipts.void', ['receipt' => $receipt]);
    }

    public function void(VoidReceiptRequest $request, Receipt $receipt): RedirectResponse
    {
        DB::transaction(function () use ($request, $receipt): void {
            $locked = Receipt::query()->lockForUpdate()->findOrFail($receipt->getKey());

            if ($locked->isVoided()) {
                throw ValidationException::withMessages(['receipt' => self::ALREADY_VOIDED_MESSAGE])
                    ->redirectTo(route('receipts.show', $receipt));
            }

            $voidedAt = now();

            $locked->forceFill([
                'status' => ReceiptStatus::Voided,
                'voided_at' => $voidedAt,
                'voided_by' => $request->user()->getKey(),
                'voided_by_name' => $request->user()->name,
                'void_reason' => $request->validated('void_reason'),
            ])->save();

            // Una venta a consumidor final no deja deudas sin dueño: sus
            // cargos se anulan con el mismo motivo, fecha y autor.
            if ($locked->isFinalConsumer()) {
                $chargeIds = Payment::query()->where('receipt_id', $locked->getKey())->pluck('charge_id');

                Charge::query()->whereIn('id', $chargeIds)->whereNull('voided_at')->orderBy('id')->lockForUpdate()->get()
                    ->each(fn (Charge $charge) => $charge->forceFill([
                        'voided_at' => $voidedAt,
                        'voided_by' => $request->user()->getKey(),
                        'void_reason' => $request->validated('void_reason'),
                    ])->save());
            }
        }, 3);

        return redirect()->route('receipts.show', $receipt)->with('status', 'Recibo anulado correctamente.');
    }

    /**
     * Recibos que cumplen la búsqueda y los filtros, sin orden. Lo comparten
     * el listado, sus totales y la versión imprimible.
     *
     * @return Builder<Receipt>
     */
    private function filtered(ReceiptListRequest $request): Builder
    {
        $search = $request->searchTerm();
        $from = $request->fromDate();
        $to = $request->toDate();
        $status = $request->statusFilter();
        $cashier = $request->cashierId();

        return Receipt::query()
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->when($from !== null, fn (Builder $query) => $query->where('issued_at', '>=', $from->copy()->startOfDay()))
            ->when($to !== null, fn (Builder $query) => $query->where('issued_at', '<=', $to->copy()->endOfDay()))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status->value))
            ->when($cashier !== null, fn (Builder $query) => $query->where('received_by', $cashier));
    }

    /**
     * Cantidad y total de emitidos y anulados de todos los recibos filtrados;
     * el ingreso neto es el total emitido.
     *
     * @param  Builder<Receipt>  $query
     * @return array{issuedCount: int, issuedTotal: string, voidedCount: int, voidedTotal: string, net: string}
     */
    private function totals(Builder $query): array
    {
        $rows = $query->toBase()
            ->selectRaw('status, COUNT(*) as receipts, COALESCE(SUM(total), 0) as total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $issued = $rows[ReceiptStatus::Issued->value] ?? null;
        $voided = $rows[ReceiptStatus::Voided->value] ?? null;
        $issuedTotal = bcadd((string) ($issued->total ?? '0'), '0', 2);

        return [
            'issuedCount' => (int) ($issued->receipts ?? 0),
            'issuedTotal' => $issuedTotal,
            'voidedCount' => (int) ($voided->receipts ?? 0),
            'voidedTotal' => bcadd((string) ($voided->total ?? '0'), '0', 2),
            'net' => $issuedTotal,
        ];
    }

    /**
     * @return array{from: string, to: string, status: string, cashier: ?int}
     */
    private function filterValues(ReceiptListRequest $request): array
    {
        return [
            'from' => $request->fromDate()?->format('Y-m-d') ?? '',
            'to' => $request->toDate()?->format('Y-m-d') ?? '',
            'status' => $request->statusFilter()?->value ?? '',
            'cashier' => $request->cashierId(),
        ];
    }

    /**
     * Solo dígitos (se aceptan guiones y espacios, como en «0601-1990-01234»,
     * y se descartan): número exacto de recibo o DNI que contenga esos dígitos.
     * Si no: nombre del estudiante tal como quedó en el recibo.
     *
     * @param  Builder<Receipt>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $digits = preg_match('/^[0-9\- ]+$/', $search) === 1 ? preg_replace('/\D/', '', $search) : '';

        if ($digits !== '') {
            $query->where(function (Builder $query) use ($digits): void {
                if (strlen($digits) <= 18) {
                    $query->where('number', (int) $digits);
                }

                $query->orWhere('student_dni', 'like', '%'.$digits.'%');
            });

            return;
        }

        $query->where('student_name', 'like', '%'.addcslashes($search, '\\%_').'%');
    }
}
