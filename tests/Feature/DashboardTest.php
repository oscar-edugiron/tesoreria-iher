<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Receipt;
use App\Models\User;
use App\Services\DashboardSummary;
use App\Services\FinancialReports;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
    }

    private function summary(): DashboardSummary
    {
        return app(DashboardSummary::class);
    }

    private function receiptAt(string $issuedAt, string $total, bool $voided = false): Receipt
    {
        $factory = $voided ? Receipt::factory()->voided() : Receipt::factory();

        return $factory->create(['issued_at' => $issuedAt, 'total' => $total]);
    }

    private function chargeFor(Enrollment $enrollment, string $amount): Charge
    {
        return Charge::factory()->create(['enrollment_id' => $enrollment->id, 'amount' => $amount]);
    }

    private function enroll(AcademicYear $year, ?Grade $grade = null, bool $withdrawn = false): Enrollment
    {
        $factory = $withdrawn ? Enrollment::factory()->withdrawn() : Enrollment::factory();

        return $factory->create([
            'academic_year_id' => $year->id,
            'grade_id' => ($grade ?? Grade::factory()->create())->id,
        ]);
    }

    public function test_dashboard_requires_a_session(): void
    {
        $this->get(route('dashboard'))->assertRedirect('/login');
    }

    public function test_dashboard_requires_the_dashboard_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertForbidden();
    }

    public function test_collected_today_and_this_month_count_only_issued_receipts_of_the_period(): void
    {
        $this->receiptAt('2027-03-15 08:00:00', '100.00');
        $this->receiptAt('2027-03-15 23:59:59', '50.50');
        $this->receiptAt('2027-03-14 12:00:00', '200.00');
        $this->receiptAt('2027-02-20 12:00:00', '1000.00');
        $this->receiptAt('2027-03-15 09:00:00', '999.00', voided: true);
        $this->receiptAt('2027-04-01 00:00:00', '400.00');

        $this->assertSame('150.50', $this->summary()->collectedToday());
        $this->assertSame('350.50', $this->summary()->collectedThisMonth());
    }

    public function test_outstanding_balance_ignores_voided_charges_and_voided_receipt_payments(): void
    {
        $scenario = $this->billingScenario();
        $enrollment = $scenario['enrollment'];

        $partial = $this->chargeFor($enrollment, '500.00');
        $this->chargeFor($enrollment, '300.00');
        Charge::factory()->voided()->create(['enrollment_id' => $enrollment->id, 'amount' => '9000.00']);
        $other = Charge::factory()->create(['amount' => '75.25']);
        $unpaidByVoid = $this->chargeFor($enrollment, '100.00');

        Receipt::factory()->paying([[$partial, '200.00']])->create();
        Receipt::factory()->voided()->paying([[$unpaidByVoid, '100.00']])->create();

        $this->assertSame('775.25', $this->summary()->outstandingBalance());
        $this->assertNotNull($other->id);
    }

    public function test_year_charges_only_include_valid_charges_of_enrollments_of_that_year(): void
    {
        $scenario = $this->billingScenario();
        $year = $scenario['year'];
        $otherEnrollment = $this->enroll(AcademicYear::factory()->create(['year' => 2026]));

        $paid = $this->chargeFor($scenario['enrollment'], '400.00');
        $this->chargeFor($scenario['enrollment'], '600.00');
        Charge::factory()->voided()->create(['enrollment_id' => $scenario['enrollment']->id, 'amount' => '5000.00']);
        $this->chargeFor($otherEnrollment, '777.00');
        Charge::factory()->create(['amount' => '321.00']);
        Receipt::factory()->paying([[$paid, '250.00']])->create();
        Receipt::factory()->voided()->paying([[$paid, '150.00']])->create();

        $result = $this->summary()->yearCharges($year);

        $this->assertSame('1000.00', $result['total']);
        $this->assertSame('250.00', $result['paid']);
        $this->assertSame('750.00', $result['pending']);
        $this->assertSame(25, $result['percentPaid']);
    }

    public function test_year_charges_with_zero_total_do_not_break(): void
    {
        $year = AcademicYear::factory()->create(['year' => 2027]);

        $result = $this->summary()->yearCharges($year);

        $this->assertSame(['total' => '0.00', 'paid' => '0.00', 'pending' => '0.00', 'percentPaid' => 0], $result);
        $this->actingAs($this->administrator())->get(route('dashboard'))->assertOk()->assertSee('Cargos del año 2027');
    }

    public function test_monthly_income_places_amounts_in_their_month_of_the_year_only(): void
    {
        $this->receiptAt('2027-01-05 10:00:00', '100.00');
        $this->receiptAt('2027-01-31 23:00:00', '25.00');
        $this->receiptAt('2027-12-31 23:59:59', '60.00');
        $this->receiptAt('2027-06-10 10:00:00', '999.00', voided: true);
        $this->receiptAt('2026-01-10 10:00:00', '500.00');
        $this->receiptAt('2028-01-01 00:00:00', '500.00');

        $income = $this->summary()->monthlyIncome(2027);

        $this->assertCount(12, $income);
        $this->assertSame('125.00', $income[0]);
        $this->assertSame('0.00', $income[5]);
        $this->assertSame('60.00', $income[11]);
    }

    public function test_enrolled_count_and_grades_exclude_withdrawn_and_other_years_in_order(): void
    {
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $second = Grade::factory()->create(['name' => 'Segundo', 'sort_order' => 2]);
        $first = Grade::factory()->create(['name' => 'Primero', 'sort_order' => 1]);
        $empty = Grade::factory()->create(['name' => 'Tercero', 'sort_order' => 3]);
        $this->enroll($year, $second);
        $this->enroll($year, $first);
        $this->enroll($year, $first);
        $this->enroll($year, $empty, withdrawn: true);
        $this->enroll(AcademicYear::factory()->create(['year' => 2026]), $first);

        $this->assertSame(3, $this->summary()->enrolledCount($year));
        $this->assertSame(
            [['name' => 'Primero', 'count' => 2], ['name' => 'Segundo', 'count' => 1]],
            $this->summary()->enrolledByGrade($year),
        );
    }

    public function test_default_year_is_the_current_calendar_year_then_the_latest(): void
    {
        $this->assertNull($this->summary()->resolveYear(null));

        AcademicYear::factory()->create(['year' => 2026]);
        AcademicYear::factory()->create(['year' => 2029]);
        $this->assertSame(2029, $this->summary()->resolveYear(null)->year);

        AcademicYear::factory()->create(['year' => 2027]);
        $this->assertSame(2027, $this->summary()->resolveYear(null)->year);
        $this->assertSame(2026, $this->summary()->resolveYear(2026)->year);
        $this->assertSame(2027, $this->summary()->resolveYear(2031)->year);
    }

    public function test_default_year_skips_an_empty_current_year_for_the_latest_one_with_enrollments(): void
    {
        $current = AcademicYear::factory()->create(['year' => 2027]);
        $year2026 = AcademicYear::factory()->create(['year' => 2026]);
        $year2025 = AcademicYear::factory()->create(['year' => 2025]);
        AcademicYear::factory()->create(['year' => 2028]);
        $this->enroll($year2025);
        $this->enroll($year2026);

        $this->assertSame(2026, $this->summary()->resolveYear(null)->year);
        $this->assertSame(2026, app(FinancialReports::class)->defaultYear()->year);
        $this->assertSame(2027, $this->summary()->resolveYear(2027)->year);

        $this->actingAs($this->administrator())->get(route('dashboard'))->assertOk()->assertSee('2026');

        $this->enroll($current);
        $this->assertSame(2027, $this->summary()->resolveYear(null)->year);
        $this->assertSame(2027, app(FinancialReports::class)->defaultYear()->year);
    }

    public function test_default_year_keeps_the_current_year_when_no_year_has_enrollments(): void
    {
        AcademicYear::factory()->create(['year' => 2027]);
        AcademicYear::factory()->create(['year' => 2026]);

        $this->assertSame(2027, $this->summary()->resolveYear(null)->year);
    }

    public function test_choosing_another_year_changes_the_figures(): void
    {
        $year2027 = AcademicYear::factory()->create(['year' => 2027]);
        $year2026 = AcademicYear::factory()->create(['year' => 2026]);
        $this->chargeFor($this->enroll($year2027), '500.00');
        $this->chargeFor($this->enroll($year2026), '333.00');
        $this->enroll($year2026);
        $this->enroll($year2026);
        $admin = $this->administrator();

        $this->receiptAt('2027-02-10 10:00:00', '41.00');
        $this->receiptAt('2026-02-10 10:00:00', '67.00');

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('Cargos del año 2027')
            ->assertSee('L 500.00')
            ->assertSee('<td>L 41.00</td>', false)
            ->assertDontSee('L 333.00')
            ->assertDontSee('<td>L 67.00</td>', false)
            ->assertSeeInOrder(['Estudiantes matriculados', 'Año 2027'])
            ->assertSee('<span class="tarjeta-cifra-numero">1</span>', false);

        $this->actingAs($admin)->get(route('dashboard', ['year' => '2026']))->assertOk()
            ->assertSee('Cargos del año 2026')
            ->assertSee('L 333.00')
            ->assertSee('<td>L 67.00</td>', false)
            ->assertDontSee('L 500.00')
            ->assertDontSee('<td>L 41.00</td>', false)
            ->assertSee('Ingresos por mes 2026')
            ->assertSee('<span class="tarjeta-cifra-numero">3</span>', false);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidYears(): array
    {
        return [
            'letters' => [['year' => 'abc']],
            'too long' => [['year' => '99999']],
            'sql injection' => [['year' => "2027' OR 1=1"]],
            'unregistered' => [['year' => '2031']],
            'array' => [['year' => ['1']]],
            'empty' => [['year' => '']],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidYears')]
    public function test_invalid_year_values_fall_back_to_the_default_year(array $query): void
    {
        AcademicYear::factory()->create(['year' => 2027]);
        AcademicYear::factory()->create(['year' => 2026]);

        $this->actingAs($this->administrator())->get(route('dashboard', $query))->assertOk()
            ->assertSee('Cargos del año 2027');
    }

    public function test_dashboard_with_only_the_dashboard_permission_shows_the_no_modules_notice(): void
    {
        AcademicYear::factory()->create(['year' => 2027]);

        $this->actingAs($this->userWith(['dashboard.view']))->get(route('dashboard'))->assertOk()
            ->assertSee('Tu usuario aún no tiene módulos asignados. Pide al administrador que te dé acceso.')
            ->assertDontSee('Estudiantes matriculados')
            ->assertDontSee('Cobrado hoy')
            ->assertDontSee('Saldo pendiente')
            ->assertDontSee('Últimos recibos')
            ->assertDontSee('name="year"', false);
    }

    public function test_students_permission_shows_enrolled_figures_but_no_money(): void
    {
        $this->receiptAt('2027-03-15 08:00:00', '100.00');
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $this->enroll($year, Grade::factory()->create(['name' => 'Cuarto']));

        $this->actingAs($this->userWith(['dashboard.view', 'students.view']))->get(route('dashboard'))->assertOk()
            ->assertSee('Estudiantes matriculados')
            ->assertSee('Matriculados por grado')
            ->assertSee('Cuarto')
            ->assertDontSee('Cobrado hoy')
            ->assertDontSee('Cobrado este mes')
            ->assertDontSee('Saldo pendiente')
            ->assertDontSee('Cargos del año')
            ->assertDontSee('Ingresos por mes')
            ->assertDontSee('Últimos recibos')
            ->assertDontSee('Tu usuario aún no tiene módulos')
            ->assertDontSee('L 100.00')
            ->assertDontSee('L 0.00')
            ->assertDontSee('receipts/', false);
    }

    public function test_receipts_permission_shows_money_but_no_student_figures(): void
    {
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $this->enroll($year, Grade::factory()->create(['name' => 'Quinto Especial']));

        $this->actingAs($this->userWith(['dashboard.view', 'receipts.view']))->get(route('dashboard'))->assertOk()
            ->assertSee('Cobrado hoy')
            ->assertSee('Cobrado este mes')
            ->assertSee('Saldo pendiente')
            ->assertSee('Cargos del año 2027')
            ->assertSee('Últimos recibos')
            ->assertDontSee('Estudiantes matriculados')
            ->assertDontSee('Matriculados por grado')
            ->assertDontSee('Quinto Especial')
            ->assertDontSee('tarjeta-cifra-numero">1<', false);
    }

    public function test_empty_database_renders_zeros_and_notices(): void
    {
        $this->actingAs($this->administrator())->get(route('dashboard'))->assertOk()
            ->assertSee('Aún no hay años académicos registrados.')
            ->assertSee('Cobrado hoy')
            ->assertSee('L 0.00')
            ->assertSee('Aún no hay recibos.');
    }

    public function test_empty_year_renders_without_errors(): void
    {
        AcademicYear::factory()->create(['year' => 2027]);

        $this->actingAs($this->administrator())->get(route('dashboard'))->assertOk()
            ->assertSee('Ingresos por mes 2027')
            ->assertSee('Aún no hay recibos.')
            ->assertSee('>L 0</text>', false)
            ->assertDontSee('>L 1</text>', false)
            ->assertDontSee('>L 3</text>', false);
    }

    public function test_latest_receipts_are_five_newest_first_with_voided_marked_and_linked(): void
    {
        $receipts = [];

        foreach (range(1, 6) as $day) {
            $receipts[$day] = $this->receiptAt('2027-03-0'.$day.' 10:00:00', '10.00', voided: $day === 5);
        }

        $this->assertSame(
            [$receipts[6]->id, $receipts[5]->id, $receipts[4]->id, $receipts[3]->id, $receipts[2]->id],
            $this->summary()->latestReceipts()->pluck('id')->all(),
        );

        $response = $this->actingAs($this->administrator())->get(route('dashboard'))->assertOk()
            ->assertSee('href="'.route('receipts.show', $receipts[5]).'"', false)
            ->assertSee('Anulado')
            ->assertSee('06/03/2027 10:00')
            ->assertDontSee('href="'.route('receipts.show', $receipts[1]).'"', false);

        $response->assertSeeInOrder([
            route('receipts.show', $receipts[6]),
            route('receipts.show', $receipts[5]),
            route('receipts.show', $receipts[2]),
        ], false);
    }

    public function test_charts_have_accessible_labels_and_equivalent_tables(): void
    {
        AcademicYear::factory()->create(['year' => 2027]);

        $html = $this->actingAs($this->administrator())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'role="img"'));
        $this->assertSame(2, substr_count($html, '<table class="solo-lectores">'));
        $this->assertStringContainsString('<polyline', $html);
        $this->assertStringContainsString('stroke-dasharray', $html);
    }

    public function test_page_has_no_scripts_and_keeps_the_home_link_as_the_current_page(): void
    {
        $html = $this->actingAs($this->administrator())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame(1, substr_count($html, 'class="lateral-enlace activo"'));
        $this->assertStringContainsString('class="lateral-enlace activo" href="'.route('dashboard').'" aria-current="page"', $html);
    }

    public function test_cards_link_to_their_modules(): void
    {
        AcademicYear::factory()->create(['year' => 2027]);

        $this->actingAs($this->administrator())->get(route('dashboard'))->assertOk()
            ->assertSee('class="tarjeta-cifra-enlace" href="'.route('students.index').'"', false)
            ->assertSee('class="tarjeta-cifra-enlace" href="'.route('receipts.index').'"', false);
    }

    public function test_year_selector_lists_registered_years_and_marks_the_shown_one(): void
    {
        AcademicYear::factory()->create(['year' => 2026]);
        AcademicYear::factory()->create(['year' => 2027]);

        $this->actingAs($this->administrator())->get(route('dashboard', ['year' => 2026]))->assertOk()
            ->assertSee('<option value="2026" selected>', false)
            ->assertSee('<option value="2027"', false)
            ->assertDontSee('<option value="2027" selected>', false);
    }
}
