<?php

namespace App\Http\Controllers;

use App\Http\Requests\BalanceReportRequest;
use App\Http\Requests\DailyIncomeReportRequest;
use App\Http\Requests\PeriodReportRequest;
use App\Http\Requests\SubsedeReportRequest;
use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\User;
use App\Services\FinancialReports;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /**
     * Permisos con los que se entra al módulo de reportes.
     *
     * @var list<string>
     */
    private const ENTRY_PERMISSIONS = ['reports.view', 'reports.income', 'receipts.view', 'subsede-contributions.view'];

    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user->canAny(self::ENTRY_PERMISSIONS), 403);

        return view('reports.index', [
            'canView' => $user->can('reports.view'),
            'canIncome' => $user->can('reports.income'),
            'canReceipts' => $user->can('receipts.view'),
            'canSubsedes' => $user->can('subsede-contributions.view'),
        ]);
    }

    public function daily(DailyIncomeReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.daily', $this->dailyData($request, $reports) + [
            'canExport' => $request->user()->can('reports.export'),
            'canFilterCashier' => $request->canFilterCashier(),
            'cashiers' => $request->canFilterCashier() ? $reports->cashiers() : [],
        ]);
    }

    public function dailyPrint(DailyIncomeReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.daily-print', $this->dailyData($request, $reports) + $this->generation($request));
    }

    public function period(PeriodReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.period', [
            'report' => $reports->periodIncome($request->fromDate(), $request->toDate()),
            'filters' => $this->periodFilters($request),
            'canExport' => $request->user()->can('reports.export'),
        ]);
    }

    public function periodPrint(PeriodReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.period-print', [
            'report' => $reports->periodIncome($request->fromDate(), $request->toDate()),
            'filters' => $this->periodFilters($request),
        ] + $this->generation($request));
    }

    public function concepts(PeriodReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.concepts', [
            'report' => $reports->conceptIncome($request->fromDate(), $request->toDate()),
            'filters' => $this->periodFilters($request),
            'canExport' => $request->user()->can('reports.export'),
        ]);
    }

    public function conceptsPrint(PeriodReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.concepts-print', [
            'report' => $reports->conceptIncome($request->fromDate(), $request->toDate()),
            'filters' => $this->periodFilters($request),
        ] + $this->generation($request));
    }

    public function subsedes(SubsedeReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.subsedes', $this->subsedeData($request, $reports) + [
            'canExport' => $request->user()->can('reports.export'),
        ]);
    }

    public function subsedesPrint(SubsedeReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.subsedes-print', $this->subsedeData($request, $reports) + $this->generation($request));
    }

    public function pending(BalanceReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.pending', $this->pendingData($request, $reports, false) + [
            'canExport' => $request->user()->can('reports.export'),
        ]);
    }

    public function pendingPrint(BalanceReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.pending-print', $this->pendingData($request, $reports, true) + $this->generation($request));
    }

    public function grade(BalanceReportRequest $request, FinancialReports $reports): View
    {
        return view('reports.grade', $this->gradeData($request, $reports) + [
            'canExport' => $request->user()->can('reports.export'),
        ]);
    }

    public function gradePrint(BalanceReportRequest $request, FinancialReports $reports): View|RedirectResponse
    {
        $data = $this->gradeData($request, $reports);

        if ($data['report'] === null) {
            return redirect()->route('reports.grade', $request->query());
        }

        return view('reports.grade-print', $data + $this->generation($request));
    }

    /**
     * Sin años académicos el reporte es null.
     *
     * @return array<string, mixed>
     */
    private function subsedeData(SubsedeReportRequest $request, FinancialReports $reports): array
    {
        $yearId = $request->academicYearId();
        $year = $yearId === null ? $reports->defaultYear() : AcademicYear::query()->find($yearId);

        return [
            'report' => $year === null ? null : $reports->subsedeContributions($year),
            'year' => $year,
            'years' => AcademicYear::query()->orderByDesc('year')->get(['id', 'year']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingData(BalanceReportRequest $request, FinancialReports $reports, bool $print): array
    {
        $options = $reports->balanceFilterOptions();
        $year = $this->balanceYear($request, $reports);
        $gradeId = $request->filterId('grade_id');
        $sectionId = $request->filterId('section_id');
        $careerId = $request->filterId('career_id');
        $printLimit = (int) config('reports.pending_print_limit', FinancialReports::PENDING_PRINT_LIMIT);

        return [
            'report' => $year === null ? null : ($print
                ? $reports->pendingBalances($year, $gradeId, $sectionId, $careerId, 1, $printLimit)
                : $reports->pendingBalances($year, $gradeId, $sectionId, $careerId, $request->filterId('page') ?? 1)),
            'printLimit' => $printLimit,
            'options' => $options,
            'filters' => $this->balanceFilters($year, $options, $gradeId, $sectionId, $careerId, null),
        ];
    }

    /**
     * El reporte es null mientras falten el año o el grado.
     *
     * @return array<string, mixed>
     */
    private function gradeData(BalanceReportRequest $request, FinancialReports $reports): array
    {
        $options = $reports->balanceFilterOptions();
        $year = $this->balanceYear($request, $reports);
        $gradeId = $request->filterId('grade_id');
        $sectionId = $request->filterId('section_id');
        $careerId = $request->filterId('career_id');
        $shiftId = $request->filterId('shift_id');

        return [
            'report' => $year === null || $gradeId === null ? null : $reports->gradeMatrix($year, $gradeId, $sectionId, $careerId, $shiftId),
            'options' => $options,
            'filters' => $this->balanceFilters($year, $options, $gradeId, $sectionId, $careerId, $shiftId),
            'months' => Charge::MONTH_NAMES,
        ];
    }

    private function balanceYear(BalanceReportRequest $request, FinancialReports $reports): ?AcademicYear
    {
        $yearId = $request->filterId('academic_year_id');

        return $yearId === null ? $reports->defaultYear() : AcademicYear::query()->find($yearId);
    }

    /**
     * @param  array<string, list<array{id: int, name: string}>>  $options
     * @return array{year: ?int, yearLabel: ?string, grade: ?int, gradeName: ?string, section: ?int, sectionName: ?string, career: ?int, careerName: ?string, shift: ?int, shiftName: ?string}
     */
    private function balanceFilters(?AcademicYear $year, array $options, ?int $gradeId, ?int $sectionId, ?int $careerId, ?int $shiftId): array
    {
        $name = function (string $list, ?int $id) use ($options): ?string {
            foreach ($options[$list] as $option) {
                if ($option['id'] === $id) {
                    return $option['name'];
                }
            }

            return null;
        };

        return [
            'year' => $year?->id,
            'yearLabel' => $year === null ? null : (string) $year->year,
            'grade' => $gradeId,
            'gradeName' => $name('grades', $gradeId),
            'section' => $sectionId,
            'sectionName' => $name('sections', $sectionId),
            'career' => $careerId,
            'careerName' => $name('careers', $careerId),
            'shift' => $shiftId,
            'shiftName' => $name('shifts', $shiftId),
        ];
    }

    /**
     * @return array{report: array<string, mixed>, filters: array{date: string, dateLabel: string, cashier: ?int, cashierName: ?string}}
     */
    private function dailyData(DailyIncomeReportRequest $request, FinancialReports $reports): array
    {
        $date = $request->reportDate();
        $cashierId = $request->cashierId();

        return [
            'report' => $reports->dailyIncome($date, $cashierId),
            'filters' => [
                'date' => $date->format('Y-m-d'),
                'dateLabel' => $date->format('d/m/Y'),
                'cashier' => $request->canFilterCashier() ? $cashierId : null,
                'cashierName' => $cashierId === null ? null : User::query()->whereKey($cashierId)->value('name'),
            ],
        ];
    }

    /**
     * @return array{from: string, to: string, fromLabel: string, toLabel: string}
     */
    private function periodFilters(PeriodReportRequest $request): array
    {
        return [
            'from' => $request->fromDate()->format('Y-m-d'),
            'to' => $request->toDate()->format('Y-m-d'),
            'fromLabel' => $request->fromDate()->format('d/m/Y'),
            'toLabel' => $request->toDate()->format('d/m/Y'),
        ];
    }

    /**
     * @return array{generatedAt: string, generatedBy: string}
     */
    private function generation(Request $request): array
    {
        return [
            'generatedAt' => now()->format('d/m/Y H:i'),
            'generatedBy' => $request->user()->name,
        ];
    }
}
