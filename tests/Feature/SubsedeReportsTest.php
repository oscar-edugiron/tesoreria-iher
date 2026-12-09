<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Receipt;
use App\Models\Subsede;
use App\Models\SubsedeContribution;
use App\Models\User;
use App\Services\DashboardSummary;
use App\Services\FinancialReports;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class SubsedeReportsTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
    }

    private function reports(): FinancialReports
    {
        return app(FinancialReports::class);
    }

    private function day(string $date = '2027-03-15'): Carbon
    {
        return Carbon::parse($date);
    }

    private function receipt(string $total, string $issuedAt = '2027-03-15 09:00:00', bool $voided = false): Receipt
    {
        $factory = $voided ? Receipt::factory()->voided() : Receipt::factory();

        return $factory->create(['issued_at' => $issuedAt, 'total' => $total]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function contribution(string $amount, string $receivedAt = '2027-03-15 09:30:00', string $state = 'create', array $attributes = []): SubsedeContribution
    {
        $factory = SubsedeContribution::factory();

        $factory = match ($state) {
            'voided' => $factory->voided(),
            'books' => $factory->books(),
            'monthly' => $factory->monthly([2]),
            default => $factory,
        };

        return $factory->create($attributes + ['amount' => $amount, 'received_at' => $receivedAt]);
    }

    public function test_the_daily_report_lists_contributions_apart_and_adds_them_to_the_total(): void
    {
        $this->receipt('100.00');
        $this->contribution('250.50', attributes: ['subsede_name' => 'El Triunfo']);
        $this->contribution('99.00', state: 'voided');
        $this->contribution('77.00', '2027-03-14 23:59:59');

        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame('350.50', $daily['total']);
        $this->assertSame('100.00', $daily['receiptsTotal']);
        $this->assertSame('250.50', $daily['subsedeTotal']);
        $this->assertSame(1, $daily['count']);
        $this->assertSame(1, $daily['subsedeCount']);
        $this->assertCount(1, $daily['subsedes']);
        $this->assertSame('El Triunfo', $daily['subsedes'][0]['subsede']);
        $this->assertSame('250.50', $daily['subsedes'][0]['total']);
        $this->assertCount(1, $daily['subsedesVoided']);
        $this->assertSame('99.00', $daily['subsedesVoided'][0]['total']);
    }

    public function test_a_day_with_only_contributions_still_adds_up(): void
    {
        $this->contribution('10.00');

        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame('10.00', $daily['total']);
        $this->assertSame('0.00', $daily['receiptsTotal']);
        $this->assertSame(0, $daily['count']);
    }

    public function test_the_daily_total_for_today_equals_the_dashboard_collected_today_with_receipts_and_contributions(): void
    {
        $this->receipt('250.25', '2027-03-15 08:00:00');
        $this->receipt('77.00', '2027-03-14 12:00:00');
        $this->receipt('5.00', '2027-03-15 09:00:00', voided: true);
        $this->contribution('1000.10', '2027-03-15 00:00:00');
        $this->contribution('2000.00', '2027-03-15 23:59:59');
        $this->contribution('3.00', '2027-03-16 00:00:00');
        $this->contribution('4000.00', state: 'voided');

        $summary = app(DashboardSummary::class);

        $this->assertSame('3250.35', $this->reports()->dailyIncome(now())['total']);
        $this->assertSame($summary->collectedToday(), $this->reports()->dailyIncome(now())['total']);
    }

    public function test_the_daily_cashier_filter_applies_to_contributions_too(): void
    {
        $mine = User::factory()->create();
        $other = User::factory()->create();
        $this->contribution('10.00', attributes: ['received_by' => $mine->id, 'received_by_name' => $mine->name]);
        $this->contribution('20.00', attributes: ['received_by' => $other->id, 'received_by_name' => $other->name]);

        $this->assertSame('10.00', $this->reports()->dailyIncome($this->day(), $mine->id)['total']);
        $this->assertSame('30.00', $this->reports()->dailyIncome($this->day())['total']);
    }

    public function test_the_dashboard_counts_contributions_in_today_this_month_and_the_monthly_chart(): void
    {
        $summary = app(DashboardSummary::class);
        $this->receipt('100.00');
        $this->contribution('50.00');
        $this->contribution('25.00', '2027-03-02 08:00:00');
        $this->contribution('10.00', '2027-04-01 08:00:00');
        $this->contribution('900.00', '2027-03-15 09:00:00', 'voided');

        $this->assertSame('150.00', $summary->collectedToday());
        $this->assertSame('175.00', $summary->collectedThisMonth());

        $income = $summary->monthlyIncome(2027);
        $this->assertSame('175.00', $income[2]);
        $this->assertSame('10.00', $income[3]);
        $this->assertSame('0.00', $income[0]);
    }

    public function test_the_outstanding_balance_does_not_change_with_contributions(): void
    {
        $summary = app(DashboardSummary::class);
        $before = $summary->outstandingBalance();

        $this->contribution('5000.00');

        $this->assertSame($before, $summary->outstandingBalance());
    }

    public function test_the_period_report_has_a_contributions_line_and_includes_them_in_the_series(): void
    {
        $this->receipt('100.00', '2027-03-10 09:00:00');
        $this->contribution('40.00', '2027-03-10 12:00:00');
        $this->contribution('60.00', '2027-03-12 12:00:00');
        $this->contribution('7.00', '2027-03-12 12:00:00', 'voided');
        $this->contribution('8.00', '2027-02-28 12:00:00');

        $period = $this->reports()->periodIncome($this->day('2027-03-01'), $this->day('2027-03-31'));

        $this->assertSame('200.00', $period['total']);
        $this->assertSame('100.00', $period['receiptsTotal']);
        $this->assertSame('100.00', $period['subsedeTotal']);
        $this->assertSame(2, $period['subsedeCount']);
        $this->assertSame(1, $period['receiptCount']);

        $line = collect($period['byConcept'])->firstWhere('name', 'Aportes de subsedes');
        $this->assertSame('100.00', $line['amount']);
        $this->assertSame(2, $line['count']);

        $series = collect($period['series'])->pluck('amount', 'key');
        $this->assertSame('140.00', $series['2027-03-10']);
        $this->assertSame('60.00', $series['2027-03-12']);
        $this->assertSame($period['total'], bcadd(array_reduce($period['series'], fn (string $sum, array $row): string => bcadd($sum, $row['amount'], 2), '0.00'), '0.00', 2));
    }

    public function test_the_period_series_by_month_includes_contributions(): void
    {
        $this->contribution('30.00', '2027-01-20 10:00:00');
        $this->contribution('12.00', '2027-04-02 10:00:00');

        $period = $this->reports()->periodIncome($this->day('2027-01-01'), $this->day('2027-06-30'));

        $this->assertSame('month', $period['granularity']);
        $this->assertSame('30.00', collect($period['series'])->firstWhere('key', '2027-01')['amount']);
        $this->assertSame('12.00', collect($period['series'])->firstWhere('key', '2027-04')['amount']);
        $this->assertSame('42.00', $period['total']);
    }

    public function test_the_concept_report_adds_one_row_per_contribution_concept(): void
    {
        $this->contribution('300.00');
        $this->contribution('150.00', state: 'books');
        $this->contribution('90.00', state: 'monthly');
        $this->contribution('40.00', state: 'monthly');
        $this->contribution('1.00', state: 'voided');

        $concepts = $this->reports()->conceptIncome($this->day('2027-03-01'), $this->day('2027-03-31'));
        $rows = collect($concepts['rows'])->keyBy('name');

        $this->assertSame('300.00', $rows['Subsedes · Matrícula']['amount']);
        $this->assertSame('150.00', $rows['Subsedes · Libros']['amount']);
        $this->assertSame('130.00', $rows['Subsedes · Aporte de mensualidad']['amount']);
        $this->assertSame(2, $rows['Subsedes · Aporte de mensualidad']['count']);
        $this->assertSame('580.00', $concepts['total']);
        $this->assertSame('580.00', $concepts['subsedeTotal']);
        $this->assertSame('0.00', $concepts['receiptsTotal']);
        $this->assertSame('51.7', $rows['Subsedes · Matrícula']['percent']);
    }

    public function test_reports_one_two_and_three_agree_with_receipts_and_contributions(): void
    {
        $scenario = $this->billingScenario();
        $charge = Charge::factory()->create(['enrollment_id' => $scenario['enrollment']->id, 'charge_concept_id' => $scenario['concepts']['enrollment']->id, 'amount' => '500.00']);
        Receipt::factory()->paying([[$charge, '500.00']])->create(['issued_at' => '2027-03-15 09:00:00']);
        $this->contribution('123.45');
        $this->contribution('10.00', state: 'books');

        $from = $this->day('2027-03-01');
        $to = $this->day('2027-03-31');
        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame('633.45', $daily['total']);
        $this->assertSame($daily['total'], $this->reports()->periodIncome($from, $to)['total']);
        $this->assertSame($daily['total'], $this->reports()->conceptIncome($from, $to)['total']);
        $this->assertSame($daily['total'], app(DashboardSummary::class)->collectedToday());
    }

    public function test_the_subsede_report_sums_per_concept_and_unites_the_months(): void
    {
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $other = AcademicYear::factory()->create(['year' => 2028]);
        $triunfo = Subsede::factory()->create(['name' => 'El Triunfo']);
        $pespire = Subsede::factory()->create(['name' => 'Pespire']);

        $this->contribution('1000.00', attributes: ['subsede_id' => $triunfo->id, 'subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id]);
        $this->contribution('200.00', state: 'books', attributes: ['subsede_id' => $triunfo->id, 'subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id]);
        $this->contribution('300.00', state: 'monthly', attributes: ['subsede_id' => $triunfo->id, 'subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id, 'months' => '2,3']);
        $this->contribution('100.00', state: 'monthly', attributes: ['subsede_id' => $triunfo->id, 'subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id, 'months' => '3,5,11']);
        $this->contribution('999.00', state: 'voided', attributes: ['subsede_id' => $triunfo->id, 'subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id]);
        $this->contribution('50.00', attributes: ['subsede_id' => $pespire->id, 'subsede_name' => 'Pespire', 'academic_year_id' => $year->id]);
        $this->contribution('7000.00', attributes: ['subsede_id' => $pespire->id, 'subsede_name' => 'Pespire', 'academic_year_id' => $other->id]);

        $report = $this->reports()->subsedeContributions($year);

        $this->assertCount(2, $report['rows']);
        [$first, $second] = $report['rows'];
        $this->assertSame('El Triunfo', $first['name']);
        $this->assertSame('1000.00', $first['enrollment']);
        $this->assertSame('200.00', $first['books']);
        $this->assertSame('400.00', $first['monthly']);
        $this->assertSame('1600.00', $first['total']);
        $this->assertSame(4, $first['count']);
        $this->assertSame(['febrero', 'marzo', 'mayo', 'noviembre'], $first['months']);
        $this->assertSame('Pespire', $second['name']);
        $this->assertSame('50.00', $second['total']);
        $this->assertSame([], $second['months']);
        $this->assertSame('1650.00', $report['totals']['total']);
        $this->assertSame('1050.00', $report['totals']['enrollment']);
    }

    public function test_the_report_pages_render_with_contributions_and_without_scripts(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $this->contribution('321.00', attributes: ['subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id]);
        $this->contribution('55.00', state: 'voided', attributes: ['void_reason' => 'Error de monto']);

        $this->actingAs($admin)->get(route('reports.daily', ['date' => '2027-03-15']))->assertOk()
            ->assertSee('Aportes de subsedes')->assertSee('El Triunfo')->assertSee('L 321.00')->assertSee('Error de monto')->assertDontSee('<script', false);
        $this->actingAs($admin)->get(route('reports.daily.print', ['date' => '2027-03-15']))->assertOk()
            ->assertSee('Aportes de subsedes')->assertSee('El Triunfo')->assertDontSee('<script', false);
        $this->actingAs($admin)->get(route('reports.period', ['from' => '2027-03-01', 'to' => '2027-03-31']))->assertOk()
            ->assertSee('Aportes de subsedes')->assertSee('L 321.00')->assertDontSee('<script', false);
        $this->actingAs($admin)->get(route('reports.period.print', ['from' => '2027-03-01', 'to' => '2027-03-31']))->assertOk()->assertSee('Aportes de subsedes');
        $this->actingAs($admin)->get(route('reports.concepts', ['from' => '2027-03-01', 'to' => '2027-03-31']))->assertOk()
            ->assertSee('Subsedes · Matrícula')->assertDontSee('<script', false);
        $this->actingAs($admin)->get(route('reports.concepts.print', ['from' => '2027-03-01', 'to' => '2027-03-31']))->assertOk()->assertSee('Subsedes · Matrícula');
        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertSee('Aportes por subsede');
    }

    public function test_the_subsede_report_page_and_print_version(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $this->contribution('300.00', state: 'monthly', attributes: ['subsede_name' => 'Marcovia', 'academic_year_id' => $year->id, 'months' => '4,5']);

        $this->actingAs($admin)->get(route('reports.subsedes', ['academic_year_id' => $year->id]))->assertOk()
            ->assertSee('Aportes por subsede')->assertSee('Marcovia')->assertSee('L 300.00')->assertSee('abril, mayo')->assertSee('2027')->assertDontSee('<script', false);
        $this->actingAs($admin)->get(route('reports.subsedes.print', ['academic_year_id' => $year->id]))->assertOk()
            ->assertSee('Marcovia')->assertSee('abril, mayo')->assertSee('Generado el')->assertDontSee('<script', false);
        $this->actingAs($admin)->get(route('reports.subsedes', ['academic_year_id' => 999999]))->assertRedirect(route('reports.subsedes'))->assertSessionHasErrors('academic_year_id');
        $this->actingAs($admin)->get(route('reports.subsedes'))->assertOk();
    }

    public function test_the_subsede_report_works_without_any_academic_year(): void
    {
        $this->actingAs($this->administrator())->get(route('reports.subsedes'))->assertOk()->assertSee('No hay años académicos');
    }

    public function test_the_daily_cashier_and_method_subtotals_add_up_to_the_total_with_contributions(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Caja']);
        $beto = User::factory()->create(['name' => 'Beto Caja']);
        Receipt::factory()->create(['issued_at' => '2027-03-15 09:00:00', 'total' => '100.00', 'received_by' => $ana->id]);
        Receipt::factory()->create(['issued_at' => '2027-03-15 10:00:00', 'total' => '40.00', 'received_by' => $ana->id]);
        $this->contribution('250.50', attributes: ['received_by' => $ana->id, 'received_by_name' => 'Ana Caja']);
        $this->contribution('30.25', attributes: ['received_by' => $beto->id, 'received_by_name' => 'Beto Caja']);
        $this->contribution('999.00', state: 'voided', attributes: ['received_by' => $beto->id, 'received_by_name' => 'Beto Caja']);

        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame('420.75', $daily['total']);
        $this->assertSame('420.75', collect($daily['byCashier'])->reduce(fn (string $sum, array $row): string => bcadd($sum, $row['total'], 2), '0.00'));
        $this->assertSame('420.75', collect($daily['byMethod'])->reduce(fn (string $sum, array $row): string => bcadd($sum, $row['total'], 2), '0.00'));

        $byCashier = collect($daily['byCashier'])->keyBy('name');
        $this->assertSame('390.50', $byCashier['Ana Caja']['total']);
        $this->assertSame(3, $byCashier['Ana Caja']['count']);
        $this->assertSame('30.25', $byCashier['Beto Caja']['total']);
        $this->assertSame(1, $byCashier['Beto Caja']['count']);

        $byMethod = collect($daily['byMethod'])->keyBy('method');
        $this->assertSame('420.75', $byMethod['Efectivo']['total']);
        $this->assertSame(4, $byMethod['Efectivo']['count']);
    }

    public function test_a_day_with_only_contributions_has_cashier_and_method_subtotals_on_screen(): void
    {
        $this->contribution('10.00', attributes: ['received_by_name' => 'Cajera Única']);

        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame([['name' => 'Cajera Única', 'count' => 1, 'total' => '10.00']], $daily['byCashier']);
        $this->assertSame([['method' => 'Efectivo', 'count' => 1, 'total' => '10.00']], $daily['byMethod']);

        $admin = $this->administrator();

        foreach (['reports.daily', 'reports.daily.print'] as $route) {
            $this->actingAs($admin)->get(route($route, ['date' => '2027-03-15']))->assertOk()
                ->assertSee('Subtotal por cajero')->assertSee('Cajera Única')->assertSee('Subtotal por forma de pago');
        }
    }

    public function test_the_cashier_filter_lists_users_who_only_received_contributions(): void
    {
        $withReceipt = User::factory()->create(['name' => 'Con Recibo']);
        $withContribution = User::factory()->create(['name' => 'Con Entrega']);
        User::factory()->create(['name' => 'Sin Nada']);
        Receipt::factory()->create(['received_by' => $withReceipt->id]);
        $this->contribution('10.00', attributes: ['received_by' => $withContribution->id, 'received_by_name' => 'Con Entrega']);
        $this->contribution('10.00', attributes: ['received_by' => $withContribution->id, 'received_by_name' => 'Con Entrega']);

        $this->assertSame(['Con Entrega', 'Con Recibo'], array_column($this->reports()->cashiers(), 'name'));
    }

    public function test_the_daily_report_links_to_contributions_only_with_the_view_permission(): void
    {
        $withoutPermission = $this->userWith(['reports.income']);
        $withPermission = $this->userWith(['reports.income', 'subsede-contributions.view']);
        $mine = fn (User $user, string $amount, string $state = 'create'): SubsedeContribution => $this->contribution($amount, state: $state, attributes: ['received_by' => $user->id, 'received_by_name' => $user->name]);
        $plain = $mine($withoutPermission, '321.00');
        $plainVoided = $mine($withoutPermission, '55.00', 'voided');
        $contribution = $mine($withPermission, '322.00');
        $voided = $mine($withPermission, '56.00', 'voided');
        $link = fn (SubsedeContribution $row): string => 'href="'.route('subsede-contributions.show', $row->id).'"';

        $without = $this->actingAs($withoutPermission)->get(route('reports.daily', ['date' => '2027-03-15']))->assertOk();
        $without->assertSee($plain->formatted_number)->assertSee($plainVoided->formatted_number);
        $this->assertStringNotContainsString($link($plain), $without->getContent());
        $this->assertStringNotContainsString($link($plainVoided), $without->getContent());

        $with = $this->actingAs($withPermission)->get(route('reports.daily', ['date' => '2027-03-15']))->assertOk();
        $this->assertStringContainsString($link($contribution), $with->getContent());
        $this->assertStringContainsString($link($voided), $with->getContent());
    }

    public function test_a_contribution_at_the_last_second_counts_in_its_day_and_one_at_midnight_does_not(): void
    {
        $this->contribution('10.00', '2027-03-15 23:59:59');
        $this->contribution('20.00', '2027-03-16 00:00:00');

        $this->assertSame('10.00', $this->reports()->dailyIncome($this->day('2027-03-15'))['total']);
        $this->assertSame('20.00', $this->reports()->dailyIncome($this->day('2027-03-16'))['total']);
        $this->assertSame('10.00', app(DashboardSummary::class)->collectedToday());

        $this->travelTo(Carbon::parse('2027-03-16 08:00:00'));
        $this->assertSame('20.00', app(DashboardSummary::class)->collectedToday());
    }
}
