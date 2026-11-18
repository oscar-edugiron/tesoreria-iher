<?php

namespace App\Services;

use App\Enums\ChargeConceptKind;
use App\Enums\ReceiptStatus;
use App\Models\Charge;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reportes de ingresos (especificación 07). Solo lee.
 *
 * Ingreso = suma de las líneas de pago (`payments.amount`) de los recibos
 * emitidos, por fecha de emisión del recibo en la zona horaria de la
 * aplicación. Los recibos anulados nunca suman. Los montos son cadenas
 * decimales con bcmath y nunca se calculan a partir de las tarifas.
 */
class FinancialReports
{
    /**
     * Más de estos días de período se resumen por mes en lugar de por día.
     */
    public const DAILY_SERIES_MAX_DAYS = 62;

    private const MONTH_LABELS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const MONTH_TITLES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    public function __construct(private readonly DashboardSummary $dashboard) {}

    /**
     * Usuarios que han emitido al menos un recibo, para el filtro de cajero.
     *
     * @return list<array{id: int, name: string}>
     */
    public function cashiers(): array
    {
        return User::query()
            ->whereIn('id', Receipt::query()->select('received_by'))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['id' => (int) $user->id, 'name' => $user->name])
            ->all();
    }

    /**
     * Reporte 1: recibos emitidos en el día, con subtotales y, aparte, los
     * recibos emitidos ese día que después se anularon (no suman).
     *
     * @return array{
     *     total: string,
     *     count: int,
     *     receipts: list<array{id: int, number: string, time: string, student: string, concepts: string, method: string, cashier: string, total: string}>,
     *     byCashier: list<array{name: string, count: int, total: string}>,
     *     byMethod: list<array{method: string, count: int, total: string}>,
     *     voided: list<array{id: int, number: string, student: string, total: string, voidedBy: string, voidedAt: string, reason: string}>
     * }
     */
    public function dailyIncome(Carbon $date, ?int $cashierId = null): array
    {
        $from = $date->copy()->startOfDay();
        $to = $date->copy()->endOfDay();

        $receipts = Receipt::query()
            ->where('status', ReceiptStatus::Issued->value)
            ->whereBetween('issued_at', [$from, $to])
            ->when($cashierId !== null, fn ($query) => $query->where('received_by', $cashierId))
            ->with(['payments' => fn ($payments) => $payments->select('id', 'receipt_id', 'description')->orderBy('id')])
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get();

        $voided = Receipt::query()
            ->where('status', ReceiptStatus::Voided->value)
            ->whereBetween('issued_at', [$from, $to])
            ->when($cashierId !== null, fn ($query) => $query->where('received_by', $cashierId))
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get();

        $total = '0.00';
        $byCashier = [];
        $byMethod = [];
        $rows = [];

        foreach ($receipts as $receipt) {
            $amount = bcadd((string) $receipt->total, '0', 2);
            $total = bcadd($total, $amount, 2);

            $cashierKey = (string) $receipt->received_by;
            $byCashier[$cashierKey] ??= ['name' => $receipt->received_by_name, 'count' => 0, 'total' => '0.00'];
            $byCashier[$cashierKey]['count']++;
            $byCashier[$cashierKey]['total'] = bcadd($byCashier[$cashierKey]['total'], $amount, 2);

            $method = $receipt->payment_method->value;
            $byMethod[$method] ??= ['method' => $method, 'count' => 0, 'total' => '0.00'];
            $byMethod[$method]['count']++;
            $byMethod[$method]['total'] = bcadd($byMethod[$method]['total'], $amount, 2);

            $rows[] = [
                'id' => (int) $receipt->id,
                'number' => $receipt->formatted_number,
                'time' => $receipt->issued_at->format('H:i'),
                'student' => $receipt->student_name,
                'concepts' => $receipt->payments->pluck('description')->implode(', '),
                'method' => $method,
                'cashier' => $receipt->received_by_name,
                'total' => $amount,
            ];
        }

        $byCashier = array_values($byCashier);
        usort($byCashier, fn (array $a, array $b): int => strcmp(mb_strtolower($a['name']), mb_strtolower($b['name'])));

        return [
            'total' => $total,
            'count' => count($rows),
            'receipts' => $rows,
            'byCashier' => $byCashier,
            'byMethod' => array_values($byMethod),
            'voided' => $voided->map(fn (Receipt $receipt): array => [
                'id' => (int) $receipt->id,
                'number' => $receipt->formatted_number,
                'student' => $receipt->student_name,
                'total' => bcadd((string) $receipt->total, '0', 2),
                'voidedBy' => (string) $receipt->voided_by_name,
                'voidedAt' => $receipt->voided_at?->format('d/m/Y H:i') ?? '',
                'reason' => (string) $receipt->void_reason,
            ])->all(),
        ];
    }

    /**
     * Reporte 2: total del período, cantidad de recibos y de líneas de pago,
     * desglose por concepto y serie por día (por mes si el período supera 62
     * días) con los días o meses sin ingresos en 0.00, más la geometría del
     * gráfico.
     *
     * @return array{
     *     total: string,
     *     receiptCount: int,
     *     paymentCount: int,
     *     byConcept: list<array{id: int, name: string, kind: string, amount: string, count: int}>,
     *     granularity: 'day'|'month',
     *     series: list<array{key: string, label: string, amount: string}>,
     *     chart: array{width: int, height: int, baseline: float, guides: list<array{y: float, textY: float, label: string}>, labels: list<array{x: float, text: string}>, points: string, area: string, dots: list<array{x: float, y: float}>}
     * }
     */
    public function periodIncome(Carbon $from, Carbon $to): array
    {
        [$start, $end] = $this->bounds($from, $to);
        $concepts = $this->conceptTotals($start, $end);

        $totals = $this->issuedReceipts($start, $end)
            ->selectRaw('COUNT(*) as receipts, COALESCE(SUM(receipts.total), 0) as total')
            ->first();

        $granularity = (int) $start->diffInDays($end->copy()->startOfDay()) + 1 > self::DAILY_SERIES_MAX_DAYS ? 'month' : 'day';
        $series = $this->series($start, $end, $granularity);

        $labels = array_column($series, 'chartLabel');
        $step = max(1, (int) ceil(count($labels) / 10));
        $labels = array_map(fn (string $label, int $index): string => $index % $step === 0 ? $label : '', $labels, array_keys($labels));

        return [
            'total' => bcadd((string) $totals->total, '0', 2),
            'receiptCount' => (int) $totals->receipts,
            'paymentCount' => array_sum(array_column($concepts['rows'], 'count')),
            'byConcept' => $concepts['rows'],
            'granularity' => $granularity,
            'series' => array_map(fn (array $row): array => array_diff_key($row, ['chartLabel' => true]), $series),
            'chart' => $this->dashboard->lineChart(array_column($series, 'amount'), $labels),
        ];
    }

    /**
     * Reporte 3: una fila por concepto con dinero en el período, agrupadas
     * por tipo (Matrícula, Mensualidad, Libros, Otro; por nombre dentro de un
     * tipo), con porcentaje del total (un decimal) y, si hubo mensualidades,
     * el detalle de febrero a noviembre.
     *
     * @return array{
     *     total: string,
     *     paymentCount: int,
     *     rows: list<array{id: int, name: string, kind: string, amount: string, count: int, percent: string}>,
     *     monthly: list<array{month: int, name: string, amount: string, count: int}>
     * }
     */
    public function conceptIncome(Carbon $from, Carbon $to): array
    {
        [$start, $end] = $this->bounds($from, $to);
        $concepts = $this->conceptTotals($start, $end);

        $total = '0.00';
        $paymentCount = 0;

        foreach ($concepts['rows'] as $row) {
            $total = bcadd($total, $row['amount'], 2);
            $paymentCount += $row['count'];
        }

        $rows = array_map(fn (array $row): array => $row + ['percent' => $this->percent($row['amount'], $total)], $concepts['rows']);

        $monthly = [];

        if ($concepts['monthly'] !== []) {
            foreach (Charge::MONTH_NAMES as $month => $name) {
                $monthly[] = [
                    'month' => $month,
                    'name' => $name,
                    'amount' => $concepts['monthly'][$month]['amount'] ?? '0.00',
                    'count' => $concepts['monthly'][$month]['count'] ?? 0,
                ];
            }
        }

        return [
            'total' => $total,
            'paymentCount' => $paymentCount,
            'rows' => $rows,
            'monthly' => $monthly,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function bounds(Carbon $from, Carbon $to): array
    {
        return [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
    }

    private function issuedReceipts(Carbon $start, Carbon $end): Builder
    {
        return DB::table('receipts')
            ->where('receipts.status', ReceiptStatus::Issued->value)
            ->whereBetween('receipts.issued_at', [$start, $end]);
    }

    /**
     * Dinero por concepto (y por mes de la mensualidad) de los recibos
     * emitidos del período: una línea de pago es un cargo y un concepto.
     *
     * @return array{rows: list<array{id: int, name: string, kind: string, amount: string, count: int}>, monthly: array<int, array{amount: string, count: int}>}
     */
    private function conceptTotals(Carbon $start, Carbon $end): array
    {
        $lines = DB::table('payments')
            ->join('receipts', 'receipts.id', '=', 'payments.receipt_id')
            ->join('charges', 'charges.id', '=', 'payments.charge_id')
            ->join('charge_concepts', 'charge_concepts.id', '=', 'charges.charge_concept_id')
            ->where('receipts.status', ReceiptStatus::Issued->value)
            ->whereBetween('receipts.issued_at', [$start, $end])
            ->groupBy('charge_concepts.id', 'charge_concepts.name', 'charge_concepts.kind', 'charges.month')
            ->selectRaw('charge_concepts.id as concept_id, charge_concepts.name as concept_name, charge_concepts.kind as concept_kind, charges.month as charge_month, SUM(payments.amount) as amount, COUNT(*) as line_count')
            ->get();

        $rows = [];
        $monthly = [];

        foreach ($lines as $line) {
            $id = (int) $line->concept_id;
            $amount = bcadd((string) $line->amount, '0', 2);

            $rows[$id] ??= ['id' => $id, 'name' => (string) $line->concept_name, 'kind' => (string) $line->concept_kind, 'amount' => '0.00', 'count' => 0];
            $rows[$id]['amount'] = bcadd($rows[$id]['amount'], $amount, 2);
            $rows[$id]['count'] += (int) $line->line_count;

            if ($line->concept_kind === ChargeConceptKind::Monthly->value && $line->charge_month !== null) {
                $month = (int) $line->charge_month;
                $monthly[$month] ??= ['amount' => '0.00', 'count' => 0];
                $monthly[$month]['amount'] = bcadd($monthly[$month]['amount'], $amount, 2);
                $monthly[$month]['count'] += (int) $line->line_count;
            }
        }

        $order = array_map(fn (ChargeConceptKind $kind): string => $kind->value, [
            ChargeConceptKind::Enrollment,
            ChargeConceptKind::Monthly,
            ChargeConceptKind::Books,
            ChargeConceptKind::Other,
        ]);

        $rows = array_values($rows);
        usort($rows, fn (array $a, array $b): int => [array_search($a['kind'], $order, true), mb_strtolower($a['name']), $a['id']]
            <=> [array_search($b['kind'], $order, true), mb_strtolower($b['name']), $b['id']]);

        return ['rows' => $rows, 'monthly' => $monthly];
    }

    /**
     * Ingresos por día o por mes, con los períodos sin ingresos en 0.00.
     *
     * @param  'day'|'month'  $granularity
     * @return list<array{key: string, label: string, chartLabel: string, amount: string}>
     */
    private function series(Carbon $start, Carbon $end, string $granularity): array
    {
        $format = $granularity === 'day' ? '%Y-%m-%d' : '%Y-%m';

        $income = $this->issuedReceipts($start, $end)
            ->selectRaw("DATE_FORMAT(receipts.issued_at, '{$format}') as bucket, SUM(receipts.total) as total")
            ->groupBy('bucket')
            ->pluck('total', 'bucket');

        $series = [];
        $cursor = $granularity === 'day' ? $start->copy()->startOfDay() : $start->copy()->startOfMonth();

        while ($cursor->lte($end)) {
            $key = $cursor->format($granularity === 'day' ? 'Y-m-d' : 'Y-m');

            $series[] = [
                'key' => $key,
                'label' => $granularity === 'day'
                    ? $cursor->format('d/m/Y')
                    : self::MONTH_TITLES[$cursor->month - 1].' '.$cursor->year,
                'chartLabel' => $granularity === 'day'
                    ? $cursor->format('d/m')
                    : self::MONTH_LABELS[$cursor->month - 1].' '.$cursor->format('y'),
                'amount' => bcadd((string) ($income[$key] ?? '0'), '0', 2),
            ];

            $granularity === 'day' ? $cursor->addDay() : $cursor->addMonthNoOverflow();
        }

        return $series;
    }

    /**
     * Porcentaje con un decimal (redondeado) calculado con bcmath; 0.0 si el
     * total es cero.
     */
    private function percent(string $amount, string $total): string
    {
        if (bccomp($total, '0', 2) === 0) {
            return '0.0';
        }

        return bcadd(bcadd(bcdiv(bcmul($amount, '100', 6), $total, 6), '0.05', 6), '0', 1);
    }
}
