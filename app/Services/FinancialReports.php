<?php

namespace App\Services;

use App\Enums\ChargeConceptKind;
use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Enums\SubsedeContributionConcept;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Charge;
use App\Models\Grade;
use App\Models\Receipt;
use App\Models\Section;
use App\Models\Shift;
use App\Models\SubsedeContribution;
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
 *
 * Las entregas emitidas de las subsedes (`subsede_contributions`, por fecha
 * `received_at`) suman en los reportes 1, 2 y 3 en una línea aparte y en el
 * total general; las anuladas nunca suman. `total` es siempre el total
 * general, con `receiptsTotal` y `subsedeTotal` por separado.
 */
class FinancialReports
{
    /**
     * Más de estos días de período se resumen por mes en lugar de por día.
     */
    public const DAILY_SERIES_MAX_DAYS = 62;

    /**
     * Estudiantes por página del reporte de saldos pendientes en pantalla.
     */
    public const PENDING_PAGE_SIZE = 30;

    /**
     * Máximo de estudiantes de la versión imprimible del reporte de saldos pendientes.
     */
    public const PENDING_PRINT_LIMIT = 500;

    private const MONTH_LABELS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const MONTH_TITLES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    public function __construct(private readonly DashboardSummary $dashboard) {}

    /**
     * Usuarios que han emitido al menos un recibo o recibido una entrega de
     * subsede, para el filtro de cajero.
     *
     * @return list<array{id: int, name: string}>
     */
    public function cashiers(): array
    {
        return User::query()
            ->where(fn ($query) => $query
                ->whereIn('id', Receipt::query()->select('received_by'))
                ->orWhereIn('id', SubsedeContribution::query()->select('received_by')))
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
     *     receiptsTotal: string,
     *     subsedeTotal: string,
     *     count: int,
     *     subsedeCount: int,
     *     subsedes: list<array{id: int, number: string, time: string, subsede: string, concept: string, months: string, students: int, receivedBy: string, total: string}>,
     *     subsedesVoided: list<array{id: int, number: string, subsede: string, concept: string, total: string, voidedBy: string, voidedAt: string, reason: string}>,
     *     receipts: list<array{id: int, number: string, time: string, student: string, concepts: string, method: string, cashier: string, total: string}>,
     *     byCashier: list<array{name: string, count: int, total: string}>,
     *     byMethod: list<array{method: string, count: int, total: string}>,
     *     voided: list<array{id: int, number: string, student: string, total: string, voidedBy: string, voidedAt: string, reason: string}>,
     *     voidedEarlier: list<array{id: int, number: string, issuedAt: string, student: string, total: string, voidedBy: string, voidedAt: string, reason: string}>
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

        $voidedEarlier = Receipt::query()
            ->where('status', ReceiptStatus::Voided->value)
            ->whereBetween('voided_at', [$from, $to])
            ->where('issued_at', '<', $from)
            ->when($cashierId !== null, fn ($query) => $query->where('received_by', $cashierId))
            ->orderBy('voided_at')
            ->orderBy('id')
            ->get();

        $contributions = SubsedeContribution::query()
            ->where('status', ReceiptStatus::Issued->value)
            ->whereBetween('received_at', [$from, $to])
            ->when($cashierId !== null, fn ($query) => $query->where('received_by', $cashierId))
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $voidedContributions = SubsedeContribution::query()
            ->where('status', ReceiptStatus::Voided->value)
            ->whereBetween('received_at', [$from, $to])
            ->when($cashierId !== null, fn ($query) => $query->where('received_by', $cashierId))
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $subsedeTotal = '0.00';
        $byCashier = [];
        $byMethod = [];

        // Las entregas de subsede suman por quien las recibió (nombre copiado) y
        // como «Efectivo» (supuesto S3 de la especificación 11), para que los
        // subtotales cuadren con el total general.
        foreach ($contributions as $contribution) {
            $amount = bcadd((string) $contribution->amount, '0', 2);
            $subsedeTotal = bcadd($subsedeTotal, $amount, 2);

            $cashierKey = (string) $contribution->received_by;
            $byCashier[$cashierKey] ??= ['name' => $contribution->received_by_name, 'count' => 0, 'total' => '0.00'];
            $byCashier[$cashierKey]['count']++;
            $byCashier[$cashierKey]['total'] = bcadd($byCashier[$cashierKey]['total'], $amount, 2);

            $method = PaymentMethod::Cash->value;
            $byMethod[$method] ??= ['method' => $method, 'count' => 0, 'total' => '0.00'];
            $byMethod[$method]['count']++;
            $byMethod[$method]['total'] = bcadd($byMethod[$method]['total'], $amount, 2);
        }

        $total = '0.00';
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
            'total' => bcadd($total, $subsedeTotal, 2),
            'receiptsTotal' => $total,
            'subsedeTotal' => $subsedeTotal,
            'count' => count($rows),
            'subsedeCount' => $contributions->count(),
            'subsedes' => $contributions->map(fn (SubsedeContribution $contribution): array => [
                'id' => (int) $contribution->id,
                'number' => $contribution->formatted_number,
                'time' => $contribution->received_at->format('H:i'),
                'subsede' => $contribution->subsede_name,
                'concept' => $contribution->concept->value,
                'months' => implode(', ', $contribution->month_names),
                'students' => (int) $contribution->students_count,
                'receivedBy' => $contribution->received_by_name,
                'total' => bcadd((string) $contribution->amount, '0', 2),
            ])->all(),
            'subsedesVoided' => $voidedContributions->map(fn (SubsedeContribution $contribution): array => [
                'id' => (int) $contribution->id,
                'number' => $contribution->formatted_number,
                'subsede' => $contribution->subsede_name,
                'concept' => $contribution->concept->value,
                'total' => bcadd((string) $contribution->amount, '0', 2),
                'voidedBy' => (string) $contribution->voided_by_name,
                'voidedAt' => $contribution->voided_at?->format('d/m/Y H:i') ?? '',
                'reason' => (string) $contribution->void_reason,
            ])->all(),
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
            'voidedEarlier' => $voidedEarlier->map(fn (Receipt $receipt): array => [
                'id' => (int) $receipt->id,
                'number' => $receipt->formatted_number,
                'issuedAt' => $receipt->issued_at->format('d/m/Y H:i'),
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
     *     receiptsTotal: string,
     *     subsedeTotal: string,
     *     subsedeCount: int,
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

        $subsede = $this->issuedContributions($start, $end)
            ->selectRaw('COUNT(*) as contributions, COALESCE(SUM(subsede_contributions.amount), 0) as total')
            ->first();
        $subsedeTotal = bcadd((string) $subsede->total, '0', 2);
        $subsedeCount = (int) $subsede->contributions;
        $receiptsTotal = bcadd((string) $totals->total, '0', 2);

        $byConcept = $concepts['rows'];

        if ($subsedeCount > 0) {
            $byConcept[] = ['id' => 0, 'name' => 'Aportes de subsedes', 'kind' => 'Subsedes', 'amount' => $subsedeTotal, 'count' => $subsedeCount];
        }

        $granularity = (int) $start->diffInDays($end->copy()->startOfDay()) + 1 > self::DAILY_SERIES_MAX_DAYS ? 'month' : 'day';
        $series = $this->series($start, $end, $granularity);

        $labels = array_column($series, 'chartLabel');
        $step = max(1, (int) ceil(count($labels) / 10));
        $labels = array_map(fn (string $label, int $index): string => $index % $step === 0 ? $label : '', $labels, array_keys($labels));

        return [
            'total' => bcadd($receiptsTotal, $subsedeTotal, 2),
            'receiptsTotal' => $receiptsTotal,
            'subsedeTotal' => $subsedeTotal,
            'subsedeCount' => $subsedeCount,
            'receiptCount' => (int) $totals->receipts,
            'paymentCount' => array_sum(array_column($concepts['rows'], 'count')),
            'byConcept' => $byConcept,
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
     *     receiptsTotal: string,
     *     subsedeTotal: string,
     *     subsedeCount: int,
     *     paymentCount: int,
     *     rows: list<array{id: int, name: string, kind: string, amount: string, count: int, percent: string}>,
     *     monthly: list<array{month: int, name: string, amount: string, count: int}>
     * }
     */
    public function conceptIncome(Carbon $from, Carbon $to): array
    {
        [$start, $end] = $this->bounds($from, $to);
        $concepts = $this->conceptTotals($start, $end);

        $receiptsTotal = '0.00';
        $paymentCount = 0;

        foreach ($concepts['rows'] as $row) {
            $receiptsTotal = bcadd($receiptsTotal, $row['amount'], 2);
            $paymentCount += $row['count'];
        }

        $subsedeRows = $this->contributionConceptRows($start, $end);
        $subsedeTotal = '0.00';
        $subsedeCount = 0;

        foreach ($subsedeRows as $row) {
            $subsedeTotal = bcadd($subsedeTotal, $row['amount'], 2);
            $subsedeCount += $row['count'];
        }

        $total = bcadd($receiptsTotal, $subsedeTotal, 2);
        $paymentCount += $subsedeCount;

        $rows = array_map(fn (array $row): array => $row + ['percent' => $this->percent($row['amount'], $total)], array_merge($concepts['rows'], $subsedeRows));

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
            'receiptsTotal' => $receiptsTotal,
            'subsedeTotal' => $subsedeTotal,
            'subsedeCount' => $subsedeCount,
            'paymentCount' => $paymentCount,
            'rows' => $rows,
            'monthly' => $monthly,
        ];
    }

    /**
     * Reporte 7: por año académico, una fila por subsede con entregas emitidas
     * y sus totales de matrícula, libros y aporte de mensualidad, más los
     * meses cubiertos por los aportes de mensualidad (unión de los meses de
     * todas sus entregas). Las anuladas no suman.
     *
     * @return array{
     *     rows: list<array{id: int, name: string, enrollment: string, books: string, monthly: string, total: string, count: int, months: list<string>}>,
     *     totals: array{enrollment: string, books: string, monthly: string, total: string, count: int}
     * }
     */
    public function subsedeContributions(AcademicYear $year): array
    {
        $contributions = SubsedeContribution::query()
            ->where('academic_year_id', $year->id)
            ->where('status', ReceiptStatus::Issued->value)
            ->orderByDesc('id')
            ->get(['id', 'subsede_id', 'subsede_name', 'concept', 'months', 'amount']);

        $columns = [
            SubsedeContributionConcept::Enrollment->value => 'enrollment',
            SubsedeContributionConcept::Books->value => 'books',
            SubsedeContributionConcept::MonthlyContribution->value => 'monthly',
        ];

        $rows = [];

        foreach ($contributions as $contribution) {
            $id = (int) $contribution->subsede_id;
            $rows[$id] ??= ['id' => $id, 'name' => $contribution->subsede_name, 'enrollment' => '0.00', 'books' => '0.00', 'monthly' => '0.00', 'total' => '0.00', 'count' => 0, 'monthNumbers' => []];

            $column = $columns[$contribution->concept->value];
            $amount = bcadd((string) $contribution->amount, '0', 2);
            $rows[$id][$column] = bcadd($rows[$id][$column], $amount, 2);
            $rows[$id]['total'] = bcadd($rows[$id]['total'], $amount, 2);
            $rows[$id]['count']++;
            $rows[$id]['monthNumbers'] = array_merge($rows[$id]['monthNumbers'], $contribution->month_numbers);
        }

        $rows = array_values($rows);
        usort($rows, fn (array $a, array $b): int => [mb_strtolower($a['name']), $a['id']] <=> [mb_strtolower($b['name']), $b['id']]);

        $totals = ['enrollment' => '0.00', 'books' => '0.00', 'monthly' => '0.00', 'total' => '0.00', 'count' => 0];

        foreach ($rows as &$row) {
            $numbers = array_values(array_unique($row['monthNumbers']));
            sort($numbers);
            $row['months'] = array_map(fn (int $month): string => Charge::MONTH_NAMES[$month] ?? (string) $month, $numbers);
            unset($row['monthNumbers']);

            foreach (['enrollment', 'books', 'monthly', 'total'] as $column) {
                $totals[$column] = bcadd($totals[$column], $row[$column], 2);
            }

            $totals['count'] += $row['count'];
        }

        unset($row);

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * El año académico que se muestra si no se pide otro: la misma regla del
     * panel (`DashboardSummary::resolveYear()`).
     */
    public function defaultYear(): ?AcademicYear
    {
        return $this->dashboard->resolveYear(null);
    }

    /**
     * Listas para los filtros de los reportes de saldos.
     *
     * @return array{years: list<array{id: int, name: string}>, grades: list<array{id: int, name: string}>, sections: list<array{id: int, name: string}>, careers: list<array{id: int, name: string}>, shifts: list<array{id: int, name: string}>}
     */
    public function balanceFilterOptions(): array
    {
        $options = fn ($query, string $column): array => $query->get(['id', $column])
            ->map(fn ($model): array => ['id' => (int) $model->id, 'name' => (string) $model->{$column}])
            ->all();

        return [
            'years' => $options(AcademicYear::query()->orderByDesc('year'), 'year'),
            'grades' => $options(Grade::query()->orderBy('sort_order')->orderBy('name')->orderBy('id'), 'name'),
            'sections' => $options(Section::query()->orderBy('name')->orderBy('id'), 'name'),
            'careers' => $options(Career::query()->orderBy('name')->orderBy('id'), 'name'),
            'shifts' => $options(Shift::query()->orderBy('name')->orderBy('id'), 'name'),
        ];
    }

    /**
     * Reporte 5: cargos vigentes con saldo de las matrículas del año (y de
     * los filtros), agrupados por estudiante y paginados por estudiante, más
     * los cargos vigentes con saldo sin matrícula de los estudiantes de la
     * página. Los totales se calculan sobre todos los estudiantes que cumplen
     * los filtros. Lo pagado son los pagos de recibos emitidos; los cargos
     * anulados no cuentan.
     *
     * @param  int  $perPage  Estudiantes por página.
     * @return array{
     *     students: list<array{id: int, name: string, dni: ?string, year: string, grade: string, section: ?string, career: ?string, amount: string, paid: string, balance: string, charges: list<array{id: int, description: string, concept: string, amount: string, paid: string, balance: string}>}>,
     *     totals: array{students: int, amount: string, paid: string, balance: string},
     *     page: array{current: int, last: int, perPage: int, total: int},
     *     unassigned: array{students: list<array{id: int, name: string, amount: string, paid: string, balance: string, charges: list<array{id: int, description: string, concept: string, amount: string, paid: string, balance: string}>}>, totals: array{students: int, amount: string, paid: string, balance: string}}
     * }
     */
    public function pendingBalances(AcademicYear $year, ?int $gradeId = null, ?int $sectionId = null, ?int $careerId = null, int $page = 1, int $perPage = self::PENDING_PAGE_SIZE): array
    {
        $perPage = max(1, $perPage);

        $filtered = fn () => DB::table('charges')
            ->join('enrollments', 'enrollments.id', '=', 'charges.enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->leftJoinSub($this->paidByCharge($this->yearChargeIds($year, $gradeId, $sectionId, $careerId)), 'paid', 'paid.charge_id', '=', 'charges.id')
            ->where('enrollments.academic_year_id', $year->id)
            ->whereNull('charges.voided_at')
            ->when($gradeId !== null, fn ($query) => $query->where('enrollments.grade_id', $gradeId))
            ->when($sectionId !== null, fn ($query) => $query->where('enrollments.section_id', $sectionId))
            ->when($careerId !== null, fn ($query) => $query->where('enrollments.career_id', $careerId))
            ->whereRaw('charges.amount > COALESCE(paid.paid_total, 0)');

        $aggregate = $filtered()
            ->selectRaw('COUNT(DISTINCT students.id) as student_count, COALESCE(SUM(charges.amount), 0) as amount_total, COALESCE(SUM(COALESCE(paid.paid_total, 0)), 0) as paid_total')
            ->first();

        $amountTotal = bcadd((string) $aggregate->amount_total, '0', 2);
        $paidTotal = bcadd((string) $aggregate->paid_total, '0', 2);

        $totals = [
            'students' => (int) $aggregate->student_count,
            'amount' => $amountTotal,
            'paid' => $paidTotal,
            'balance' => bcsub($amountTotal, $paidTotal, 2),
        ];

        $lastPage = max(1, (int) ceil($totals['students'] / $perPage));
        $current = min(max(1, $page), $lastPage);

        $studentIds = $filtered()
            ->groupBy('students.id', 'students.last_names', 'students.first_names')
            ->orderBy('students.last_names')
            ->orderBy('students.first_names')
            ->orderBy('students.id')
            ->forPage($current, $perPage)
            ->pluck('students.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $students = [];

        if ($studentIds !== []) {
            $rows = DB::table('charges')
                ->join('enrollments', 'enrollments.id', '=', 'charges.enrollment_id')
                ->join('students', 'students.id', '=', 'enrollments.student_id')
                ->join('grades', 'grades.id', '=', 'enrollments.grade_id')
                ->leftJoin('sections', 'sections.id', '=', 'enrollments.section_id')
                ->leftJoin('careers', 'careers.id', '=', 'enrollments.career_id')
                ->join('charge_concepts', 'charge_concepts.id', '=', 'charges.charge_concept_id')
                ->leftJoinSub($this->paidByCharge($this->yearChargeIds($year, $gradeId, $sectionId, $careerId, $studentIds)), 'paid', 'paid.charge_id', '=', 'charges.id')
                ->where('enrollments.academic_year_id', $year->id)
                ->whereIn('enrollments.student_id', $studentIds)
                ->whereNull('charges.voided_at')
                ->when($gradeId !== null, fn ($query) => $query->where('enrollments.grade_id', $gradeId))
                ->when($sectionId !== null, fn ($query) => $query->where('enrollments.section_id', $sectionId))
                ->when($careerId !== null, fn ($query) => $query->where('enrollments.career_id', $careerId))
                ->whereRaw('charges.amount > COALESCE(paid.paid_total, 0)')
                ->orderBy('students.last_names')
                ->orderBy('students.first_names')
                ->orderBy('students.id')
                ->orderByRaw('FIELD(charge_concepts.kind, ?, ?, ?, ?)', $this->kindOrder())
                ->orderBy('charges.month')
                ->orderBy('charges.id')
                ->select([
                    'students.id as student_id', 'students.first_names', 'students.last_names', 'students.dni',
                    'grades.name as grade_name', 'sections.name as section_name', 'careers.name as career_name',
                    'charges.id as charge_id', 'charges.description', 'charge_concepts.name as concept_name', 'charges.amount',
                    DB::raw('COALESCE(paid.paid_total, 0) as paid_total'),
                ])
                ->cursor();

            foreach ($rows as $row) {
                $id = (int) $row->student_id;

                $students[$id] ??= [
                    'id' => $id,
                    'name' => $row->first_names.' '.$row->last_names,
                    'dni' => $this->formatDni($row->dni),
                    'year' => (string) $year->year,
                    'grade' => (string) $row->grade_name,
                    'section' => $row->section_name,
                    'career' => $row->career_name,
                    'amount' => '0.00',
                    'paid' => '0.00',
                    'balance' => '0.00',
                    'charges' => [],
                ];

                $charge = $this->chargeLine($row);
                $students[$id]['charges'][] = $charge;
                $this->addLine($students[$id], $charge);
            }
        }

        return [
            'students' => array_values($students),
            'totals' => $totals,
            'page' => ['current' => $current, 'last' => $lastPage, 'perPage' => $perPage, 'total' => $totals['students']],
            'unassigned' => $this->unassignedBalances($students),
        ];
    }

    /**
     * Ids de los cargos de las matrículas del año y los filtros (y, si se
     * indican, de esos estudiantes), para acotar lo pagado.
     *
     * @param  list<int>|null  $studentIds
     */
    private function yearChargeIds(AcademicYear $year, ?int $gradeId, ?int $sectionId, ?int $careerId, ?array $studentIds = null): Builder
    {
        return DB::table('charges')
            ->join('enrollments', 'enrollments.id', '=', 'charges.enrollment_id')
            ->where('enrollments.academic_year_id', $year->id)
            ->when($gradeId !== null, fn ($query) => $query->where('enrollments.grade_id', $gradeId))
            ->when($sectionId !== null, fn ($query) => $query->where('enrollments.section_id', $sectionId))
            ->when($careerId !== null, fn ($query) => $query->where('enrollments.career_id', $careerId))
            ->when($studentIds !== null, fn ($query) => $query->whereIn('enrollments.student_id', $studentIds))
            ->select('charges.id');
    }

    /**
     * Reporte 4: una fila por matrícula del año y grado (y filtros) con lo
     * pagado y el estado de cada cargo vigente de la matrícula (matrícula,
     * febrero a noviembre, libros) y la suma de los cargos de tipo Otro (los
     * de la matrícula y, solo en el año más reciente del estudiante, los que
     * no tienen matrícula).
     *
     * @return array{
     *     rows: list<array{number: int, enrollmentId: int, studentId: int, name: string, dni: ?string, section: ?string, withdrawn: bool, enrollment: ?array{paid: string, pending: string, status: string}, months: array<int, ?array{paid: string, pending: string, status: string}>, books: ?array{paid: string, pending: string, status: string}, other: ?array{paid: string, pending: string}, paid: string, pending: string}>,
     *     totals: array{enrollment: string, months: array<int, string>, books: string, other: string, paid: string, pending: string}
     * }
     */
    public function gradeMatrix(AcademicYear $year, int $gradeId, ?int $sectionId = null, ?int $careerId = null, ?int $shiftId = null): array
    {
        $enrollments = fn () => DB::table('enrollments')
            ->where('enrollments.academic_year_id', $year->id)
            ->where('enrollments.grade_id', $gradeId)
            ->when($sectionId !== null, fn ($query) => $query->where('enrollments.section_id', $sectionId))
            ->when($careerId !== null, fn ($query) => $query->where('enrollments.career_id', $careerId))
            ->when($shiftId !== null, fn ($query) => $query->where('enrollments.shift_id', $shiftId));

        $people = $enrollments()
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->leftJoin('sections', 'sections.id', '=', 'enrollments.section_id')
            ->orderBy('students.last_names')
            ->orderBy('students.first_names')
            ->orderBy('enrollments.id')
            ->get(['enrollments.id as enrollment_id', 'enrollments.student_id', 'enrollments.status', 'students.first_names', 'students.last_names', 'students.dni', 'sections.name as section_name']);

        $totals = ['enrollment' => '0.00', 'months' => array_fill_keys(array_keys(Charge::MONTH_NAMES), '0.00'), 'books' => '0.00', 'other' => '0.00', 'paid' => '0.00', 'pending' => '0.00'];

        if ($people->isEmpty()) {
            return ['rows' => [], 'totals' => $totals];
        }

        $byEnrollment = [];

        $charges = DB::table('charges')
            ->join('charge_concepts', 'charge_concepts.id', '=', 'charges.charge_concept_id')
            ->leftJoinSub($this->paidByCharge(DB::table('charges')->select('charges.id')->whereIn('charges.enrollment_id', $enrollments()->select('enrollments.id'))), 'paid', 'paid.charge_id', '=', 'charges.id')
            ->whereNull('charges.voided_at')
            ->whereIn('charges.enrollment_id', $enrollments()->select('enrollments.id'))
            ->select(['charges.enrollment_id', 'charges.month', 'charge_concepts.kind', 'charges.amount', DB::raw('COALESCE(paid.paid_total, 0) as paid_total')])
            ->cursor();

        foreach ($charges as $charge) {
            $amounts = ['amount' => bcadd((string) $charge->amount, '0', 2), 'paid' => bcadd((string) $charge->paid_total, '0', 2)];
            $id = (int) $charge->enrollment_id;
            $byEnrollment[$id] ??= ['enrollment' => null, 'books' => null, 'months' => [], 'other' => null];

            if ($charge->kind === ChargeConceptKind::Enrollment->value) {
                $byEnrollment[$id]['enrollment'] = $this->mergeCell($byEnrollment[$id]['enrollment'], $amounts);
            } elseif ($charge->kind === ChargeConceptKind::Books->value) {
                $byEnrollment[$id]['books'] = $this->mergeCell($byEnrollment[$id]['books'], $amounts);
            } elseif ($charge->kind === ChargeConceptKind::Monthly->value && $charge->month !== null) {
                $month = (int) $charge->month;
                $byEnrollment[$id]['months'][$month] = $this->mergeCell($byEnrollment[$id]['months'][$month] ?? null, $amounts);
            } else {
                $byEnrollment[$id]['other'] = $this->mergeOther($byEnrollment[$id]['other'], $amounts);
            }
        }

        $latestYears = DB::table('enrollments')
            ->join('academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
            ->whereIn('enrollments.student_id', $enrollments()->select('enrollments.student_id'))
            ->groupBy('enrollments.student_id')
            ->selectRaw('enrollments.student_id, MAX(academic_years.year) as latest_year')
            ->pluck('latest_year', 'student_id');

        $eligible = $people->pluck('student_id')
            ->filter(fn ($id): bool => (int) ($latestYears[$id] ?? 0) === (int) $year->year)
            ->map(fn ($id): int => (int) $id)
            ->all();
        $unassignedOther = [];

        foreach (array_chunk($eligible, 1000) as $chunk) {
            $lines = DB::table('charges')
                ->join('charge_concepts', 'charge_concepts.id', '=', 'charges.charge_concept_id')
                ->leftJoinSub($this->paidByCharge(DB::table('charges')->select('charges.id')->whereNull('charges.enrollment_id')->whereIn('charges.student_id', $chunk)), 'paid', 'paid.charge_id', '=', 'charges.id')
                ->whereNull('charges.enrollment_id')
                ->whereNull('charges.voided_at')
                ->where('charge_concepts.kind', ChargeConceptKind::Other->value)
                ->whereIn('charges.student_id', $chunk)
                ->select(['charges.student_id', 'charges.amount', DB::raw('COALESCE(paid.paid_total, 0) as paid_total')])
                ->cursor();

            foreach ($lines as $line) {
                $unassignedOther[(int) $line->student_id] = $this->mergeOther(
                    $unassignedOther[(int) $line->student_id] ?? null,
                    ['amount' => bcadd((string) $line->amount, '0', 2), 'paid' => bcadd((string) $line->paid_total, '0', 2)],
                );
            }
        }

        $rows = [];

        foreach ($people as $index => $person) {
            $entry = $byEnrollment[(int) $person->enrollment_id] ?? ['enrollment' => null, 'books' => null, 'months' => [], 'other' => null];
            $other = $this->mergeOtherCells($entry['other'], $unassignedOther[(int) $person->student_id] ?? null);

            $enrollmentCell = $this->cell($entry['enrollment']);
            $booksCell = $this->cell($entry['books']);
            $monthCells = [];

            foreach (Charge::MONTH_NAMES as $month => $name) {
                $monthCells[$month] = $this->cell($entry['months'][$month] ?? null);
            }

            $paid = '0.00';
            $pending = '0.00';

            foreach ([$enrollmentCell, $booksCell, $other, ...array_values($monthCells)] as $cell) {
                if ($cell !== null) {
                    $paid = bcadd($paid, $cell['paid'], 2);
                    $pending = bcadd($pending, $cell['pending'], 2);
                }
            }

            $totals['enrollment'] = bcadd($totals['enrollment'], $enrollmentCell['paid'] ?? '0.00', 2);
            $totals['books'] = bcadd($totals['books'], $booksCell['paid'] ?? '0.00', 2);
            $totals['other'] = bcadd($totals['other'], $other['paid'] ?? '0.00', 2);

            foreach ($monthCells as $month => $cell) {
                $totals['months'][$month] = bcadd($totals['months'][$month], $cell['paid'] ?? '0.00', 2);
            }

            $totals['paid'] = bcadd($totals['paid'], $paid, 2);
            $totals['pending'] = bcadd($totals['pending'], $pending, 2);

            $rows[] = [
                'number' => $index + 1,
                'enrollmentId' => (int) $person->enrollment_id,
                'studentId' => (int) $person->student_id,
                'name' => $person->first_names.' '.$person->last_names,
                'dni' => $this->formatDni($person->dni),
                'section' => $person->section_name,
                'withdrawn' => $person->status === 'Retirado',
                'enrollment' => $enrollmentCell,
                'months' => $monthCells,
                'books' => $booksCell,
                'other' => $other,
                'paid' => $paid,
                'pending' => $pending,
            ];
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * Lo pagado por cargo (solo recibos emitidos), para unir a una consulta.
     * Se acota a los cargos de la subconsulta para no agrupar todos los pagos.
     *
     * @param  Builder  $chargeIds  Consulta que selecciona un solo campo: el id de los cargos del reporte.
     */
    private function paidByCharge(Builder $chargeIds): Builder
    {
        return DB::table('payments')
            ->join('receipts', 'receipts.id', '=', 'payments.receipt_id')
            ->where('receipts.status', ReceiptStatus::Issued->value)
            ->whereIn('payments.charge_id', $chargeIds)
            ->groupBy('payments.charge_id')
            ->selectRaw('payments.charge_id, SUM(payments.amount) as paid_total');
    }

    /**
     * Orden de los cargos como en el estado de cuenta: matrícula, libros,
     * mensualidades y otros.
     *
     * @return list<string>
     */
    private function kindOrder(): array
    {
        return [
            ChargeConceptKind::Enrollment->value,
            ChargeConceptKind::Books->value,
            ChargeConceptKind::Monthly->value,
            ChargeConceptKind::Other->value,
        ];
    }

    /**
     * @return array{students: int, amount: string, paid: string, balance: string}
     */
    private function emptyTotals(): array
    {
        return ['students' => 0, 'amount' => '0.00', 'paid' => '0.00', 'balance' => '0.00'];
    }

    /**
     * @return array{id: int, description: string, concept: string, amount: string, paid: string, balance: string}
     */
    private function chargeLine(object $row): array
    {
        $amount = bcadd((string) $row->amount, '0', 2);
        $paid = bcadd((string) $row->paid_total, '0', 2);

        return [
            'id' => (int) $row->charge_id,
            'description' => (string) $row->description,
            'concept' => (string) $row->concept_name,
            'amount' => $amount,
            'paid' => $paid,
            'balance' => bcsub($amount, $paid, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $target
     * @param  array{amount: string, paid: string, balance: string}  $line
     */
    private function addLine(array &$target, array $line): void
    {
        $target['amount'] = bcadd($target['amount'], $line['amount'], 2);
        $target['paid'] = bcadd($target['paid'], $line['paid'], 2);
        $target['balance'] = bcadd($target['balance'], $line['balance'], 2);
    }

    /**
     * Cargos vigentes con saldo y sin matrícula de los estudiantes de la
     * página, en el mismo orden de estudiantes.
     *
     * @param  array<int, array<string, mixed>>  $students
     * @return array{students: list<array{id: int, name: string, amount: string, paid: string, balance: string, charges: list<array{id: int, description: string, concept: string, amount: string, paid: string, balance: string}>}>, totals: array{students: int, amount: string, paid: string, balance: string}}
     */
    private function unassignedBalances(array $students): array
    {
        $byStudent = [];

        foreach (array_chunk(array_keys($students), 1000) as $chunk) {
            $lines = DB::table('charges')
                ->join('charge_concepts', 'charge_concepts.id', '=', 'charges.charge_concept_id')
                ->leftJoinSub($this->paidByCharge(DB::table('charges')->select('charges.id')->whereNull('charges.enrollment_id')->whereIn('charges.student_id', $chunk)), 'paid', 'paid.charge_id', '=', 'charges.id')
                ->whereNull('charges.enrollment_id')
                ->whereNull('charges.voided_at')
                ->whereIn('charges.student_id', $chunk)
                ->whereRaw('charges.amount > COALESCE(paid.paid_total, 0)')
                ->orderBy('charges.id')
                ->select(['charges.student_id', 'charges.id as charge_id', 'charges.description', 'charge_concepts.name as concept_name', 'charges.amount', DB::raw('COALESCE(paid.paid_total, 0) as paid_total')])
                ->cursor();

            foreach ($lines as $line) {
                $byStudent[(int) $line->student_id][] = $this->chargeLine($line);
            }
        }

        $result = [];
        $totals = $this->emptyTotals();

        foreach ($students as $id => $student) {
            if (! isset($byStudent[$id])) {
                continue;
            }

            $entry = ['id' => $id, 'name' => $student['name'], 'amount' => '0.00', 'paid' => '0.00', 'balance' => '0.00', 'charges' => $byStudent[$id]];

            foreach ($byStudent[$id] as $line) {
                $this->addLine($entry, $line);
                $this->addLine($totals, $line);
            }

            $result[] = $entry;
        }

        $totals['students'] = count($result);

        return ['students' => $result, 'totals' => $totals];
    }

    private function formatDni(?string $dni): ?string
    {
        if ($dni === null || strlen($dni) !== 13) {
            return $dni;
        }

        return substr($dni, 0, 4).'-'.substr($dni, 4, 4).'-'.substr($dni, 8);
    }

    /**
     * @param  array{amount: string, paid: string}|null  $cell
     * @param  array{amount: string, paid: string}  $add
     * @return array{amount: string, paid: string}
     */
    private function mergeCell(?array $cell, array $add): array
    {
        return [
            'amount' => bcadd($cell['amount'] ?? '0.00', $add['amount'], 2),
            'paid' => bcadd($cell['paid'] ?? '0.00', $add['paid'], 2),
        ];
    }

    /**
     * @param  array{paid: string, pending: string}|null  $cell
     * @param  array{amount: string, paid: string}  $add
     * @return array{paid: string, pending: string}
     */
    private function mergeOther(?array $cell, array $add): array
    {
        return [
            'paid' => bcadd($cell['paid'] ?? '0.00', $add['paid'], 2),
            'pending' => bcadd($cell['pending'] ?? '0.00', bcsub($add['amount'], $add['paid'], 2), 2),
        ];
    }

    /**
     * @param  array{paid: string, pending: string}|null  $first
     * @param  array{paid: string, pending: string}|null  $second
     * @return array{paid: string, pending: string}|null
     */
    private function mergeOtherCells(?array $first, ?array $second): ?array
    {
        if ($first === null || $second === null) {
            return $first ?? $second;
        }

        return ['paid' => bcadd($first['paid'], $second['paid'], 2), 'pending' => bcadd($first['pending'], $second['pending'], 2)];
    }

    /**
     * @param  array{amount: string, paid: string}|null  $cell
     * @return array{paid: string, pending: string, status: string}|null
     */
    private function cell(?array $cell): ?array
    {
        if ($cell === null) {
            return null;
        }

        $pending = bcsub($cell['amount'], $cell['paid'], 2);

        if (bccomp($pending, '0', 2) <= 0) {
            return ['paid' => $cell['paid'], 'pending' => '0.00', 'status' => 'Pagado'];
        }

        return ['paid' => $cell['paid'], 'pending' => $pending, 'status' => bccomp($cell['paid'], '0', 2) > 0 ? 'Parcial' : 'Pendiente'];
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

    private function issuedContributions(Carbon $start, Carbon $end): Builder
    {
        return DB::table('subsede_contributions')
            ->where('subsede_contributions.status', ReceiptStatus::Issued->value)
            ->whereBetween('subsede_contributions.received_at', [$start, $end]);
    }

    /**
     * Una fila por concepto de las entregas emitidas del período, en el orden
     * Matrícula, Libros, Aporte de mensualidad; solo los que tienen dinero.
     *
     * @return list<array{id: int, name: string, kind: string, amount: string, count: int}>
     */
    private function contributionConceptRows(Carbon $start, Carbon $end): array
    {
        $totals = $this->issuedContributions($start, $end)
            ->groupBy('subsede_contributions.concept')
            ->selectRaw('subsede_contributions.concept as concept, SUM(subsede_contributions.amount) as amount, COUNT(*) as contributions')
            ->get()
            ->keyBy('concept');

        $rows = [];

        foreach (SubsedeContributionConcept::cases() as $concept) {
            $row = $totals[$concept->value] ?? null;

            if ($row !== null) {
                $rows[] = ['id' => 0, 'name' => 'Subsedes · '.$concept->value, 'kind' => 'Subsedes', 'amount' => bcadd((string) $row->amount, '0', 2), 'count' => (int) $row->contributions];
            }
        }

        return $rows;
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

        $contributionIncome = $this->issuedContributions($start, $end)
            ->selectRaw("DATE_FORMAT(subsede_contributions.received_at, '{$format}') as bucket, SUM(subsede_contributions.amount) as total")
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
                'amount' => bcadd(bcadd((string) ($income[$key] ?? '0'), '0', 2), bcadd((string) ($contributionIncome[$key] ?? '0'), '0', 2), 2),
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
