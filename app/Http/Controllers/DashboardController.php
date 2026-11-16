<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Receipt;
use App\Services\DashboardSummary;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardSummary $summary): View
    {
        $user = $request->user();
        $canSeeStudents = $user->can('students.view');
        $canSeeReceipts = $user->can('receipts.view');

        $requested = $request->query('year');
        $requestedYear = is_string($requested) && preg_match('/^\d{4}$/', $requested) === 1 ? (int) $requested : null;
        $year = ($canSeeStudents || $canSeeReceipts) ? $summary->resolveYear($requestedYear) : null;

        return view('dashboard', [
            'canSeeStudents' => $canSeeStudents,
            'canSeeReceipts' => $canSeeReceipts,
            'hasModules' => $canSeeStudents || $canSeeReceipts,
            'year' => $year?->year,
            'years' => ($canSeeStudents || $canSeeReceipts) ? $summary->availableYears() : [],
            'students' => $canSeeStudents && $year !== null ? $this->studentBlocks($summary, $year) : null,
            'money' => $canSeeReceipts ? $this->moneyBlocks($summary, $year) : null,
        ]);
    }

    /**
     * @return array{enrolled: int, grades: list<array{name: string, count: int, width: string}>}
     */
    private function studentBlocks(DashboardSummary $summary, AcademicYear $year): array
    {
        return [
            'enrolled' => $summary->enrolledCount($year),
            'grades' => $summary->gradeBars($summary->enrolledByGrade($year)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function moneyBlocks(DashboardSummary $summary, ?AcademicYear $year): array
    {
        $blocks = [
            'today' => Money::format($summary->collectedToday()),
            'month' => Money::format($summary->collectedThisMonth()),
            'balance' => Money::format($summary->outstandingBalance()),
            'receipts' => $summary->latestReceipts()->map(fn (Receipt $receipt): array => [
                'url' => route('receipts.show', $receipt),
                'number' => $receipt->formatted_number,
                'student' => $receipt->student_name,
                'date' => $receipt->issued_at->format('d/m/Y H:i'),
                'total' => $receipt->formatted_total,
                'voided' => $receipt->isVoided(),
                'status' => $receipt->status->value,
            ])->all(),
            'charges' => null,
            'income' => null,
        ];

        if ($year === null) {
            return $blocks;
        }

        $charges = $summary->yearCharges($year);
        $income = $summary->monthlyIncome($year->year);
        $months = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

        $blocks['charges'] = [
            'total' => Money::format($charges['total']),
            'paid' => Money::format($charges['paid']),
            'pending' => Money::format($charges['pending']),
            'percent' => $charges['percentPaid'],
            'ring' => $summary->ringGeometry($charges),
        ];
        $blocks['income'] = [
            'chart' => $summary->incomeChart($income),
            'rows' => array_map(fn (string $amount, string $month): array => ['month' => $month, 'amount' => Money::format($amount)], $income, $months),
        ];

        return $blocks;
    }
}
