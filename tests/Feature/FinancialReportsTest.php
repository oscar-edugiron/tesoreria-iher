<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Receipt;
use App\Models\User;
use App\Services\DashboardSummary;
use App\Services\FinancialReports;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class FinancialReportsTest extends TestCase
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

    /**
     * Un cargo de matrícula (500.00) y uno de febrero (800.00) de la matrícula del escenario.
     *
     * @param  array<string, mixed>  $scenario
     * @return array{enrollment: Charge, february: Charge}
     */
    private function charges(array $scenario): array
    {
        return [
            'enrollment' => Charge::factory()->create([
                'enrollment_id' => $scenario['enrollment']->id,
                'charge_concept_id' => $scenario['concepts']['enrollment']->id,
                'description' => 'Matrícula 2027',
                'amount' => '500.00',
            ]),
            'february' => Charge::factory()->create([
                'enrollment_id' => $scenario['enrollment']->id,
                'charge_concept_id' => $scenario['concepts']['monthly']->id,
                'month' => 2,
                'description' => 'Mensualidad febrero',
                'amount' => '800.00',
            ]),
        ];
    }

    /**
     * @param  list<array{0: Charge, 1: string}>  $lines
     */
    private function receipt(array $lines, string $issuedAt = '2027-03-15 09:30:00', bool $voided = false, ?User $cashier = null): Receipt
    {
        $factory = Receipt::factory()->paying($lines);

        if ($voided) {
            $factory = $factory->voided();
        }

        $attributes = ['issued_at' => $issuedAt];

        if ($cashier !== null) {
            $attributes['received_by'] = $cashier->id;
        }

        return $factory->create($attributes);
    }

    private function day(string $date = '2027-03-15'): Carbon
    {
        return Carbon::parse($date);
    }

    public function test_one_receipt_is_split_between_its_concepts_and_all_reports_agree(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $receipt = $this->receipt([[$charges['enrollment'], '500.00'], [$charges['february'], '500.00']]);

        $daily = $this->reports()->dailyIncome($this->day());
        $period = $this->reports()->periodIncome($this->day('2027-03-01'), $this->day('2027-03-31'));
        $concepts = $this->reports()->conceptIncome($this->day('2027-03-01'), $this->day('2027-03-31'));

        $this->assertSame('1000.00', $daily['total']);
        $this->assertSame(1, $daily['count']);
        $this->assertSame('1000.00', $period['total']);
        $this->assertSame(1, $period['receiptCount']);
        $this->assertSame(2, $period['paymentCount']);
        $this->assertSame('1000.00', $concepts['total']);
        $this->assertCount(2, $concepts['rows']);
        $this->assertSame(['Matrícula', 'Mensualidad'], array_column($concepts['rows'], 'name'));
        $this->assertSame(['500.00', '500.00'], array_column($concepts['rows'], 'amount'));
        $this->assertSame(['50.0', '50.0'], array_column($concepts['rows'], 'percent'));
        $this->assertSame($receipt->total, $concepts['total']);
        $this->assertSame((string) Receipt::query()->sum('total'), $period['total']);
        $this->assertSame($period['total'], $concepts['total']);
        $this->assertSame('500.00', $concepts['monthly'][0]['amount']);
        $this->assertSame('febrero', $concepts['monthly'][0]['name']);
        $this->assertSame(array_sum(array_column($period['byConcept'], 'count')), $period['paymentCount']);
    }

    public function test_a_voided_receipt_adds_nothing_but_is_listed_as_voided_in_the_daily_report(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['enrollment'], '500.00']]);
        $voided = $this->receipt([[$charges['february'], '800.00']], voided: true);

        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame('500.00', $daily['total']);
        $this->assertSame(1, $daily['count']);
        $this->assertCount(1, $daily['voided']);
        $this->assertSame($voided->formatted_number, $daily['voided'][0]['number']);
        $this->assertSame($voided->voided_by_name, $daily['voided'][0]['voidedBy']);
        $this->assertSame($voided->void_reason, $daily['voided'][0]['reason']);
        $this->assertSame('500.00', $this->reports()->periodIncome($this->day('2027-03-01'), $this->day('2027-03-31'))['total']);
        $this->assertSame('500.00', $this->reports()->conceptIncome($this->day('2027-03-01'), $this->day('2027-03-31'))['total']);

        $this->actingAs($this->administrator())->get(route('reports.daily'))->assertOk()
            ->assertSee('Recibos emitidos este día que fueron anulados')
            ->assertSee('Recibos de días anteriores anulados en esta fecha')
            ->assertSee($voided->void_reason);
    }

    public function test_receipts_from_earlier_days_voided_on_the_date_are_listed_apart_and_never_add_up(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['enrollment'], '500.00']]);
        $yesterday = $this->receipt([[$charges['february'], '800.00']], issuedAt: '2027-03-14 16:45:00', voided: true);
        $tomorrowVoid = $this->receipt([[$charges['february'], '100.00']], issuedAt: '2027-03-13 09:00:00', voided: true);
        $tomorrowVoid->forceFill(['voided_at' => '2027-03-16 08:00:00'])->saveQuietly();

        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame('500.00', $daily['total']);
        $this->assertSame(1, $daily['count']);
        $this->assertSame([], $daily['voided']);
        $this->assertCount(1, $daily['voidedEarlier']);
        $this->assertSame($yesterday->formatted_number, $daily['voidedEarlier'][0]['number']);
        $this->assertSame('14/03/2027 16:45', $daily['voidedEarlier'][0]['issuedAt']);
        $this->assertSame('800.00', $daily['voidedEarlier'][0]['total']);
        $this->assertSame($yesterday->voided_by_name, $daily['voidedEarlier'][0]['voidedBy']);
        $this->assertSame($yesterday->void_reason, $daily['voidedEarlier'][0]['reason']);
        $this->assertSame('0.00', $this->reports()->dailyIncome($this->day('2027-03-14'))['total']);
        $this->assertSame([], $this->reports()->dailyIncome($this->day('2027-03-14'))['voidedEarlier']);

        $admin = $this->administrator();
        $this->actingAs($admin)->get(route('reports.daily'))->assertOk()
            ->assertSee('Recibos de días anteriores anulados en esta fecha')
            ->assertSee($yesterday->formatted_number)
            ->assertSee('14/03/2027 16:45')
            ->assertSee($yesterday->void_reason);
        $this->actingAs($admin)->get(route('reports.daily.print'))->assertOk()
            ->assertSee('Recibos de días anteriores anulados en esta fecha')
            ->assertSee($yesterday->formatted_number)
            ->assertSee($yesterday->void_reason);
    }

    public function test_the_cashier_filter_applies_to_the_earlier_days_voided_list(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $mine = User::factory()->create();
        $other = User::factory()->create();
        $this->receipt([[$charges['enrollment'], '500.00']], issuedAt: '2027-03-14 10:00:00', voided: true, cashier: $mine);
        $this->receipt([[$charges['february'], '800.00']], issuedAt: '2027-03-14 11:00:00', voided: true, cashier: $other);

        $this->assertCount(2, $this->reports()->dailyIncome($this->day())['voidedEarlier']);
        $this->assertCount(1, $this->reports()->dailyIncome($this->day(), $mine->id)['voidedEarlier']);
        $this->assertSame('500.00', $this->reports()->dailyIncome($this->day(), $mine->id)['voidedEarlier'][0]['total']);
    }

    public function test_a_partial_payment_counts_only_what_was_paid(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['february'], '300.00']]);

        $this->assertSame('300.00', $this->reports()->dailyIncome($this->day())['total']);
        $this->assertSame('300.00', $this->reports()->conceptIncome($this->day('2027-03-01'), $this->day('2027-03-31'))['rows'][0]['amount']);
    }

    public function test_day_boundaries_are_inclusive_at_midnight_and_the_last_second(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['enrollment'], '100.00']], '2027-03-15 00:00:00');
        $this->receipt([[$charges['enrollment'], '10.00']], '2027-03-15 23:59:59');
        $this->receipt([[$charges['enrollment'], '1.00']], '2027-03-16 00:00:00');
        $this->receipt([[$charges['enrollment'], '1000.00']], '2027-03-14 23:59:59');

        $daily = $this->reports()->dailyIncome($this->day('2027-03-15'));

        $this->assertSame('110.00', $daily['total']);
        $this->assertSame(2, $daily['count']);
        $this->assertSame('111.00', $this->reports()->periodIncome($this->day('2027-03-15'), $this->day('2027-03-16'))['total']);
    }

    public function test_the_daily_total_for_today_equals_the_dashboard_collected_today(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['enrollment'], '250.25']], '2027-03-15 08:00:00');
        $this->receipt([[$charges['february'], '100.00']], '2027-03-15 23:59:59');
        $this->receipt([[$charges['february'], '77.00']], '2027-03-14 12:00:00');
        $this->receipt([[$charges['february'], '5.00']], '2027-03-15 09:00:00', voided: true);

        $this->assertSame(app(DashboardSummary::class)->collectedToday(), $this->reports()->dailyIncome(now())['total']);
    }

    public function test_changing_a_fee_after_paying_does_not_change_any_report(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['enrollment'], '500.00']]);

        DB::table('fees')->update(['amount' => '9999.00']);

        $this->assertSame('500.00', $this->reports()->dailyIncome($this->day())['total']);
        $this->assertSame('500.00', $this->reports()->periodIncome($this->day('2027-03-01'), $this->day('2027-03-31'))['total']);
        $this->assertSame('500.00', $this->reports()->conceptIncome($this->day('2027-03-01'), $this->day('2027-03-31'))['total']);
    }

    public function test_the_period_series_is_daily_up_to_62_days_with_zero_days_included(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['enrollment'], '100.00']], '2027-03-02 10:00:00');
        $this->receipt([[$charges['enrollment'], '50.00']], '2027-03-04 10:00:00');

        $period = $this->reports()->periodIncome($this->day('2027-03-01'), $this->day('2027-03-05'));

        $this->assertSame('day', $period['granularity']);
        $this->assertCount(5, $period['series']);
        $this->assertSame(['0.00', '100.00', '0.00', '50.00', '0.00'], array_column($period['series'], 'amount'));
        $this->assertArrayHasKey('chart', $period);
        $this->assertCount(62, $this->reports()->periodIncome($this->day('2027-01-01'), $this->day('2027-03-03'))['series']);
        $this->assertSame('day', $this->reports()->periodIncome($this->day('2027-01-01'), $this->day('2027-03-03'))['granularity']);
    }

    public function test_the_period_series_is_monthly_when_the_period_exceeds_62_days(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['enrollment'], '100.00']], '2027-01-10 10:00:00');
        $this->receipt([[$charges['enrollment'], '40.00']], '2027-03-02 10:00:00');

        $period = $this->reports()->periodIncome($this->day('2027-01-01'), $this->day('2027-03-04'));

        $this->assertSame('month', $period['granularity']);
        $this->assertCount(3, $period['series']);
        $this->assertSame(['100.00', '0.00', '40.00'], array_column($period['series'], 'amount'));
        $this->assertSame('140.00', $period['total']);
    }

    public function test_daily_report_lists_receipts_with_totals_by_cashier_and_method(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $ana = User::factory()->create(['name' => 'Ana Cajera']);
        $beto = User::factory()->create(['name' => 'Beto Cajero']);
        $this->receipt([[$charges['enrollment'], '100.00'], [$charges['february'], '50.00']], '2027-03-15 08:05:00', cashier: $ana);
        $this->receipt([[$charges['february'], '25.00']], '2027-03-15 11:00:00', cashier: $beto);

        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame('175.00', $daily['total']);
        $this->assertCount(2, $daily['receipts']);
        $this->assertSame('08:05', $daily['receipts'][0]['time']);
        $this->assertSame('Matrícula 2027, Mensualidad febrero', $daily['receipts'][0]['concepts']);
        $this->assertSame('Ana Cajera', $daily['receipts'][0]['cashier']);
        $this->assertSame([['name' => 'Ana Cajera', 'count' => 1, 'total' => '150.00'], ['name' => 'Beto Cajero', 'count' => 1, 'total' => '25.00']], array_map(fn (array $row): array => array_intersect_key($row, array_flip(['name', 'count', 'total'])), $daily['byCashier']));
        $this->assertSame([['method' => 'Efectivo', 'count' => 2, 'total' => '175.00']], $daily['byMethod']);

        $onlyBeto = $this->reports()->dailyIncome($this->day(), $beto->id);
        $this->assertSame('25.00', $onlyBeto['total']);
        $this->assertCount(1, $onlyBeto['receipts']);
    }

    public function test_concepts_are_grouped_by_kind_in_order_and_other_by_name(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $books = Charge::factory()->create(['enrollment_id' => $scenario['enrollment']->id, 'charge_concept_id' => $scenario['concepts']['books']->id, 'amount' => '1250.50']);
        $zeta = Charge::factory()->create(['charge_concept_id' => ChargeConcept::factory()->other()->create(['name' => 'Zeta'])->id, 'amount' => '10.00']);
        $alfa = Charge::factory()->create(['charge_concept_id' => ChargeConcept::factory()->other()->create(['name' => 'Alfa'])->id, 'amount' => '10.00']);
        $this->receipt([[$zeta, '10.00'], [$books, '100.00'], [$charges['february'], '100.00'], [$alfa, '10.00'], [$charges['enrollment'], '100.00']]);

        $rows = $this->reports()->conceptIncome($this->day('2027-03-01'), $this->day('2027-03-31'))['rows'];

        $this->assertSame(['Matrícula', 'Mensualidad', 'Libros', 'Alfa', 'Zeta'], array_column($rows, 'name'));
        $this->assertSame(['Matrícula', 'Mensualidad', 'Libros', 'Otro', 'Otro'], array_column($rows, 'kind'));
    }

    public function test_percentages_with_a_zero_total_are_zero_and_reports_are_empty(): void
    {
        $concepts = $this->reports()->conceptIncome($this->day('2027-03-01'), $this->day('2027-03-31'));
        $period = $this->reports()->periodIncome($this->day('2027-03-01'), $this->day('2027-03-31'));
        $daily = $this->reports()->dailyIncome($this->day());

        $this->assertSame([], $concepts['rows']);
        $this->assertSame('0.00', $concepts['total']);
        $this->assertSame('0.00', $period['total']);
        $this->assertSame(0, $period['receiptCount']);
        $this->assertSame('0.00', $daily['total']);
        $this->assertSame([], $daily['receipts']);
        $this->assertSame([], $daily['voided']);
    }

    public function test_empty_states_are_shown_in_every_report(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('reports.daily'))->assertOk()->assertSee('No hay recibos en esta fecha.');
        $this->actingAs($admin)->get(route('reports.period'))->assertOk()->assertSee('No hay ingresos en este período.');
        $this->actingAs($admin)->get(route('reports.concepts'))->assertOk()->assertSee('No hay ingresos en este período.');
    }

    public function test_pages_show_the_amounts_with_money_format(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $this->receipt([[$charges['enrollment'], '500.00'], [$charges['february'], '500.00']]);
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('reports.daily'))->assertOk()->assertSee('L 1,000.00')->assertSee('Matrícula 2027');
        $this->actingAs($admin)->get(route('reports.period'))->assertOk()->assertSee('L 1,000.00');
        $this->actingAs($admin)->get(route('reports.concepts'))->assertOk()->assertSee('L 500.00')->assertSee('50.0 %')->assertSee('Febrero');
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'fecha diaria inválida' => ['reports.daily', ['date' => '2027-02-30'], 'date'],
            'fecha diaria con texto' => ['reports.daily', ['date' => 'ayer'], 'date'],
            'fecha diaria como arreglo' => ['reports.daily', ['date' => ['2027-03-01']], 'date'],
            'fecha diaria futura' => ['reports.daily', ['date' => '2027-03-16'], 'date'],
            'cajero inexistente' => ['reports.daily', ['cashier' => '999999'], 'cashier'],
            'cajero con texto' => ['reports.daily', ['cashier' => 'abc'], 'cashier'],
            'período invertido' => ['reports.period', ['from' => '2027-03-10', 'to' => '2027-03-01'], 'to'],
            'período inválido' => ['reports.period', ['from' => '2027-13-01', 'to' => '2027-03-01'], 'from'],
            'período de más de 366 días' => ['reports.period', ['from' => '2026-01-01', 'to' => '2027-01-02'], 'to'],
            'período sin fecha final' => ['reports.period', ['from' => '2027-03-01'], 'to'],
            'conceptos invertido' => ['reports.concepts', ['from' => '2027-03-10', 'to' => '2027-03-01'], 'to'],
            'conceptos de más de 366 días' => ['reports.concepts', ['from' => '2026-01-01', 'to' => '2027-01-02'], 'to'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_give_validation_errors_and_never_a_server_error(string $routeName, array $query, string $field): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route($routeName, $query))->assertRedirect(route($routeName))->assertSessionHasErrors($field);
        $this->actingAs($admin)->get(route($routeName.'.print', $query))->assertRedirect(route($routeName))->assertSessionHasErrors($field);
        $this->actingAs($admin)->followingRedirects()->get(route($routeName, $query))->assertOk();
    }

    public function test_a_period_of_exactly_366_days_and_today_are_accepted(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('reports.period', ['from' => '2026-01-01', 'to' => '2027-01-01']))->assertOk()->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('reports.daily', ['date' => '2027-03-15']))->assertOk()->assertSessionHasNoErrors();
    }

    public function test_default_filters_are_today_and_the_current_month(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('reports.daily'))->assertOk()->assertSee('value="2027-03-15"', false);
        $this->actingAs($admin)->get(route('reports.period'))->assertOk()
            ->assertSee('value="2027-03-01"', false)
            ->assertSee('value="2027-03-31"', false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function incomeRoutes(): array
    {
        return [
            'diario' => ['reports.daily'],
            'período' => ['reports.period'],
            'conceptos' => ['reports.concepts'],
        ];
    }

    #[DataProvider('incomeRoutes')]
    public function test_income_reports_require_the_income_permission(string $routeName): void
    {
        $scenario = $this->billingScenario();
        $reader = $this->userWith(['reports.income']);
        $this->receipt([[$this->charges($scenario)['enrollment'], '123.45']], cashier: $reader);

        $this->get(route($routeName))->assertRedirect('/login');
        $this->actingAs($this->userWith(['reports.view', 'reports.export', 'receipts.view']))->get(route($routeName))->assertForbidden();
        $this->actingAs($reader)->get(route($routeName))->assertOk()->assertSee('123.45');
    }

    #[DataProvider('incomeRoutes')]
    public function test_print_versions_require_income_and_export_and_the_button_follows_export(string $routeName): void
    {
        $this->actingAs($this->userWith(['reports.income']))->get(route($routeName.'.print'))->assertForbidden();
        $this->actingAs($this->userWith(['reports.export']))->get(route($routeName.'.print'))->assertForbidden();
        $this->actingAs($this->userWith(['reports.income']))->get(route($routeName))->assertOk()
            ->assertDontSee('Imprimir / Guardar PDF')
            ->assertDontSee(route($routeName.'.print'), false);
        $this->actingAs($this->userWith(['reports.income', 'reports.export']))->get(route($routeName.'.print'))->assertOk();
        $this->actingAs($this->userWith(['reports.income', 'reports.export']))->get(route($routeName))->assertOk()
            ->assertSee('Imprimir / Guardar PDF')
            ->assertSee(route($routeName.'.print'), false);
    }

    public function test_the_index_needs_one_of_the_three_permissions_and_shows_only_allowed_cards(): void
    {
        $this->get(route('reports.index'))->assertRedirect('/login');
        $this->actingAs($this->userWith(['users.view']))->get(route('reports.index'))->assertForbidden();

        $this->actingAs($this->userWith(['reports.view']))->get(route('reports.index'))->assertOk()
            ->assertDontSee(route('reports.daily'), false)
            ->assertDontSee(route('receipts.index'), false);

        $this->actingAs($this->userWith(['receipts.view']))->get(route('reports.index'))->assertOk()
            ->assertDontSee(route('reports.daily'), false)
            ->assertSee(route('receipts.index'), false);

        $this->actingAs($this->userWith(['reports.income']))->get(route('reports.index'))->assertOk()
            ->assertSee(route('reports.daily'), false)
            ->assertSee(route('reports.period'), false)
            ->assertSee(route('reports.concepts'), false)
            ->assertDontSee('href="'.route('receipts.index').'"', false);
    }

    public function test_the_cashier_filter_needs_its_permission_and_without_it_only_own_receipts_show(): void
    {
        $scenario = $this->billingScenario();
        $charges = $this->charges($scenario);
        $me = $this->userWith(['reports.income']);
        $other = User::factory()->create(['name' => 'Otra Cajera']);
        $this->receipt([[$charges['enrollment'], '100.00']], cashier: $me);
        $this->receipt([[$charges['february'], '33.00']], cashier: $other);

        $this->actingAs($me)->get(route('reports.daily', ['cashier' => $other->id]))->assertOk()
            ->assertDontSee('name="cashier"', false)
            ->assertSee('L 100.00')
            ->assertDontSee('L 33.00');

        $withFilter = $this->userWith(['reports.income', 'reports.filter-cashier']);
        $this->actingAs($withFilter)->get(route('reports.daily'))->assertOk()
            ->assertSee('name="cashier"', false)
            ->assertSee('L 133.00');
        $this->actingAs($withFilter)->get(route('reports.daily', ['cashier' => $other->id]))->assertOk()
            ->assertSee('L 33.00')
            ->assertDontSee('L 100.00');
    }

    public function test_print_versions_have_the_letterhead_filters_generation_line_and_no_scripts(): void
    {
        $scenario = $this->billingScenario();
        $this->receipt([[$this->charges($scenario)['enrollment'], '500.00']]);
        $user = $this->userWith(['reports.income', 'reports.export', 'reports.filter-cashier']);
        $user->forceFill(['name' => 'Marta Impresora'])->save();

        foreach ([
            ['reports.daily.print', ['date' => '2027-03-15'], 'Ingresos diarios', '15/03/2027'],
            ['reports.period.print', ['from' => '2027-03-01', 'to' => '2027-03-31'], 'Ingresos por período', '01/03/2027'],
            ['reports.concepts.print', ['from' => '2027-03-01', 'to' => '2027-03-31'], 'Ingresos por concepto', '31/03/2027'],
        ] as [$routeName, $query, $title, $filter]) {
            $response = $this->actingAs($user)->get(route($routeName, $query))->assertOk()
                ->assertSee('Instituto Hondureño de Educación por Radio')
                ->assertSee('Sede Choluteca')
                ->assertSee('img/logo-iher.webp', false)
                ->assertSee($title)
                ->assertSee($filter)
                ->assertSee('Generado el 15/03/2027 10:00 por Marta Impresora')
                ->assertSee('Use Ctrl+P para imprimir o guardar como PDF')
                ->assertSee('Volver al reporte')
                ->assertSee('L 500.00')
                ->assertDontSee('lateral-enlace', false);
            $this->assertStringNotContainsString('<script', $response->getContent());
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $response->getContent());
        }
    }

    public function test_report_pages_have_no_scripts(): void
    {
        $admin = $this->administrator();

        foreach (['reports.index', 'reports.daily', 'reports.period', 'reports.concepts'] as $routeName) {
            $this->assertStringNotContainsString('<script', $this->actingAs($admin)->get(route($routeName))->assertOk()->getContent());
        }
    }

    public function test_the_sidebar_link_follows_the_permissions_and_is_active_only_in_report_views(): void
    {
        foreach (['reports.view', 'reports.income', 'receipts.view'] as $permission) {
            $this->actingAs($this->userWith(['students.view', $permission]))->get(route('students.index'))->assertOk()
                ->assertSee('href="'.route('reports.index').'"', false);
        }

        $this->actingAs($this->userWith(['students.view', 'reports.export']))->get(route('students.index'))->assertOk()
            ->assertDontSee('href="'.route('reports.index').'"', false);

        $admin = $this->administrator();
        $students = $this->actingAs($admin)->get(route('students.index'))->assertOk()->getContent();
        $this->assertStringContainsString('href="'.route('reports.index').'"', $students);
        $this->assertStringNotContainsString('lateral-enlace activo" href="'.route('reports.index').'"', $students);
        $this->assertSame(1, substr_count($students, 'lateral-enlace activo'));

        foreach (['reports.index', 'reports.daily', 'reports.period', 'reports.concepts'] as $routeName) {
            $html = $this->actingAs($admin)->get(route($routeName))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'lateral-enlace activo'), $routeName);
            $this->assertStringContainsString('lateral-enlace activo" href="'.route('reports.index').'" aria-current="page"', $html, $routeName);
        }
    }
}
