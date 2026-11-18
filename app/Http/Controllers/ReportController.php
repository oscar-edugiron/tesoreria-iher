<?php

namespace App\Http\Controllers;

use App\Http\Requests\DailyIncomeReportRequest;
use App\Http\Requests\PeriodReportRequest;
use App\Models\User;
use App\Services\FinancialReports;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /**
     * Permisos con los que se entra al módulo de reportes.
     *
     * @var list<string>
     */
    private const ENTRY_PERMISSIONS = ['reports.view', 'reports.income', 'receipts.view'];

    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user->canAny(self::ENTRY_PERMISSIONS), 403);

        return view('reports.index', [
            'canIncome' => $user->can('reports.income'),
            'canReceipts' => $user->can('receipts.view'),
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
