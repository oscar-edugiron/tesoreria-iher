<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\ReceiptStatus;
use App\Models\AcademicYear;
use App\Models\Receipt;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas agregadas y geometría de los gráficos del panel de inicio. Solo
 * lee. Los montos son cadenas decimales (bcmath); los flotantes se usan
 * únicamente para calcular coordenadas de dibujo.
 */
class DashboardSummary
{
    private const MONTH_LABELS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /**
     * El año académico a mostrar: el pedido si existe; si no, el del año
     * calendario actual, salvo que no tenga matrículas y otro año sí las tenga
     * (entonces el más reciente con matrículas); si no, el más reciente. Null
     * si no hay años.
     */
    public function resolveYear(?int $requested): ?AcademicYear
    {
        if ($requested !== null) {
            $year = AcademicYear::query()->where('year', $requested)->first();

            if ($year !== null) {
                return $year;
            }
        }

        $current = AcademicYear::query()->where('year', now()->year)->first();

        if ($current !== null && $current->enrollments()->exists()) {
            return $current;
        }

        return AcademicYear::query()->whereHas('enrollments')->orderByDesc('year')->first()
            ?? $current
            ?? AcademicYear::query()->orderByDesc('year')->first();
    }

    /**
     * Los números de año registrados, del más reciente al más antiguo.
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        return AcademicYear::query()->orderByDesc('year')->pluck('year')->map(fn ($year): int => (int) $year)->all();
    }

    public function enrolledCount(AcademicYear $year): int
    {
        return $this->enrolledEnrollments($year)->count();
    }

    public function collectedToday(): string
    {
        return $this->collectedBetween(now()->startOfDay(), now()->endOfDay());
    }

    public function collectedThisMonth(): string
    {
        return $this->collectedBetween(now()->startOfMonth(), now()->endOfMonth());
    }

    /**
     * Cargos vigentes de todos los años menos lo pagado en recibos emitidos.
     */
    public function outstandingBalance(): string
    {
        // Las ventas a consumidor final (cargos sin estudiante) no son saldo
        // por cobrar.
        $charged = (string) DB::table('charges')->whereNull('voided_at')->whereNotNull('student_id')->sum('amount');
        $paid = (string) $this->activePayments()->whereNotNull('charges.student_id')->sum('payments.amount');

        return bcsub(bcadd($charged, '0', 2), bcadd($paid, '0', 2), 2);
    }

    /**
     * Cargos vigentes ligados a matrículas del año: total, pagado, pendiente
     * y porcentaje pagado entero.
     *
     * @return array{total: string, paid: string, pending: string, percentPaid: int}
     */
    public function yearCharges(AcademicYear $year): array
    {
        $total = bcadd((string) DB::table('charges')
            ->join('enrollments', 'enrollments.id', '=', 'charges.enrollment_id')
            ->where('enrollments.academic_year_id', $year->id)
            ->whereNull('charges.voided_at')
            ->sum('charges.amount'), '0', 2);

        $paid = bcadd((string) $this->activePayments()
            ->join('enrollments', 'enrollments.id', '=', 'charges.enrollment_id')
            ->where('enrollments.academic_year_id', $year->id)
            ->sum('payments.amount'), '0', 2);

        $percent = bccomp($total, '0', 2) === 0 ? 0 : (int) bcdiv(bcmul($paid, '100', 2), $total, 0);

        return [
            'total' => $total,
            'paid' => $paid,
            'pending' => bcsub($total, $paid, 2),
            'percentPaid' => min(100, $percent),
        ];
    }

    /**
     * Lo cobrado en cada mes (enero a diciembre) del año calendario dado,
     * solo con recibos y entregas de subsedes emitidos.
     *
     * @return list<string>
     */
    public function monthlyIncome(int $calendarYear): array
    {
        $start = Carbon::create($calendarYear, 1, 1)->startOfYear();

        $rows = DB::table('receipts')
            ->where('status', ReceiptStatus::Issued->value)
            ->whereBetween('issued_at', [$start, $start->copy()->endOfYear()])
            ->selectRaw('MONTH(issued_at) as month, SUM(total) as total')
            ->groupBy('month')
            ->pluck('total', 'month');

        $contributionRows = DB::table('subsede_contributions')
            ->where('status', ReceiptStatus::Issued->value)
            ->whereBetween('received_at', [$start, $start->copy()->endOfYear()])
            ->selectRaw('MONTH(received_at) as month, SUM(amount) as total')
            ->groupBy('month')
            ->pluck('total', 'month');

        $income = [];

        foreach (range(1, 12) as $month) {
            $income[] = bcadd(bcadd((string) ($rows[$month] ?? '0'), '0', 2), bcadd((string) ($contributionRows[$month] ?? '0'), '0', 2), 2);
        }

        return $income;
    }

    /**
     * Matriculados del año por grado, por `sort_order` y luego nombre; solo
     * grados con al menos una matrícula vigente.
     *
     * @return list<array{name: string, count: int}>
     */
    public function enrolledByGrade(AcademicYear $year): array
    {
        return $this->enrolledEnrollments($year)
            ->join('grades', 'grades.id', '=', 'enrollments.grade_id')
            ->groupBy('grades.id', 'grades.name', 'grades.sort_order')
            ->orderBy('grades.sort_order')
            ->orderBy('grades.name')
            ->selectRaw('grades.name as name, COUNT(*) as total')
            ->get()
            ->map(fn (object $row): array => ['name' => (string) $row->name, 'count' => (int) $row->total])
            ->all();
    }

    /**
     * Los 5 recibos más recientes, de cualquier estado.
     *
     * @return Collection<int, Receipt>
     */
    public function latestReceipts(): Collection
    {
        return Receipt::query()->orderByDesc('issued_at')->orderByDesc('id')->limit(5)->get();
    }

    /**
     * Geometría del anillo. Los círculos usan `pathLength="100"`, así que el
     * arco pagado es el porcentaje exacto del contorno.
     *
     * @param  array{total: string, paid: string, pending: string, percentPaid: int}  $charges
     * @return array{paidDash: string, trackDash: string}
     */
    public function ringGeometry(array $charges): array
    {
        $paid = bccomp($charges['total'], '0', 2) === 0
            ? 0.0
            : min(100.0, max(0.0, (float) bcdiv(bcmul($charges['paid'], '100', 4), $charges['total'], 2)));

        return [
            'paidDash' => $this->number($paid).' '.$this->number(100 - $paid),
            'trackDash' => '100 0',
        ];
    }

    /**
     * Geometría del gráfico de área y línea de ingresos mensuales
     * (viewBox 640 x 300).
     *
     * @param  list<string>  $income
     * @return array{width: int, height: int, baseline: float, guides: list<array{y: float, textY: float, label: string}>, labels: list<array{x: float, text: string}>, points: string, area: string, dots: list<array{x: float, y: float}>}
     */
    public function incomeChart(array $income): array
    {
        return $this->lineChart($income, self::MONTH_LABELS);
    }

    /**
     * Geometría de un gráfico de área y línea (viewBox 640 x 300) con un punto
     * por valor. Una etiqueta vacía no se dibuja (sirve para espaciar las del
     * eje cuando hay muchos puntos). Con un solo punto se centra.
     *
     * @param  list<string>  $values
     * @param  list<string>  $labelTexts  Una etiqueta por valor.
     * @return array{width: int, height: int, baseline: float, guides: list<array{y: float, textY: float, label: string}>, labels: list<array{x: float, text: string}>, points: string, area: string, dots: list<array{x: float, y: float}>}
     */
    public function lineChart(array $values, array $labelTexts): array
    {
        $width = 640;
        $height = 300;
        $left = 96.0;
        $right = 616.0;
        $top = 20.0;
        $bottom = 252.0;

        $maximum = 0.0;

        foreach ($values as $value) {
            $maximum = max($maximum, (float) $value);
        }

        $step = $this->niceStep($maximum / 3);
        $axisMaximum = $step * 3;

        $guides = [];

        // Sin ingresos solo se dibuja la guía de cero, para no sugerir una escala.
        foreach ($maximum > 0 ? range(0, 3) : [0] as $tick) {
            $guideY = round($bottom - ($bottom - $top) * $tick / 3, 1);
            $guides[] = [
                'y' => $guideY,
                'textY' => $guideY + 4,
                'label' => 'L '.number_format($step * $tick),
            ];
        }

        $labels = [];
        $dots = [];
        $points = [];
        $count = count($values);
        $spacing = $count > 1 ? ($right - $left) / ($count - 1) : 0.0;

        foreach (array_values($values) as $index => $value) {
            $x = $count > 1 ? round($left + $spacing * $index, 1) : round(($left + $right) / 2, 1);
            $y = round($bottom - ($bottom - $top) * ((float) $value / $axisMaximum), 1);

            if (($labelTexts[$index] ?? '') !== '') {
                $labels[] = ['x' => $x, 'text' => $labelTexts[$index]];
            }

            $dots[] = ['x' => $x, 'y' => $y];
            $points[] = $this->number($x).','.$this->number($y);
        }

        $line = implode(' ', $points);
        $firstX = $dots[0]['x'] ?? $left;
        $lastX = $dots[$count - 1]['x'] ?? $right;

        return [
            'width' => $width,
            'height' => $height,
            'baseline' => $bottom,
            'guides' => $guides,
            'labels' => $labels,
            'points' => $line,
            'area' => $line.' '.$this->number($lastX).','.$this->number($bottom).' '.$this->number($firstX).','.$this->number($bottom),
            'dots' => $dots,
        ];
    }

    /**
     * Ancho porcentual de cada barra respecto a la mayor.
     *
     * @param  list<array{name: string, count: int}>  $grades
     * @return list<array{name: string, count: int, width: string}>
     */
    public function gradeBars(array $grades): array
    {
        $maximum = max(array_merge([1], array_column($grades, 'count')));

        return array_map(fn (array $grade): array => $grade + [
            'width' => $this->number(round($grade['count'] / $maximum * 100, 1)),
        ], $grades);
    }

    /**
     * Pagos de recibos emitidos sobre cargos vigentes.
     */
    private function activePayments(): Builder
    {
        return DB::table('payments')
            ->join('receipts', 'receipts.id', '=', 'payments.receipt_id')
            ->join('charges', 'charges.id', '=', 'payments.charge_id')
            ->where('receipts.status', ReceiptStatus::Issued->value)
            ->whereNull('charges.voided_at');
    }

    private function enrolledEnrollments(AcademicYear $year): Builder
    {
        return DB::table('enrollments')
            ->where('enrollments.academic_year_id', $year->id)
            ->where('enrollments.status', EnrollmentStatus::Enrolled->value);
    }

    private function collectedBetween(Carbon $from, Carbon $to): string
    {
        $receipts = DB::table('receipts')
            ->where('status', ReceiptStatus::Issued->value)
            ->whereBetween('issued_at', [$from, $to])
            ->sum('total');

        $contributions = DB::table('subsede_contributions')
            ->where('status', ReceiptStatus::Issued->value)
            ->whereBetween('received_at', [$from, $to])
            ->sum('amount');

        return bcadd(bcadd((string) $receipts, '0', 2), bcadd((string) $contributions, '0', 2), 2);
    }

    /**
     * El menor paso 1, 2 o 5 por potencia de diez que alcanza el valor (mínimo 1).
     */
    private function niceStep(float $value): int
    {
        $step = 1;

        while (true) {
            foreach ([1, 2, 5] as $multiple) {
                if ($step * $multiple >= $value) {
                    return $step * $multiple;
                }
            }

            $step *= 10;
        }
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }
}
