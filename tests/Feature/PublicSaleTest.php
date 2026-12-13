<?php

namespace Tests\Feature;

use App\Enums\ChargeConceptKind;
use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\DashboardSummary;
use App\Services\FinancialReports;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class PublicSaleTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private function shirt(string $price = '250.00', string $name = 'Camisa'): ChargeConcept
    {
        return ChargeConcept::factory()->other()->create(['name' => $name, 'public_price' => $price]);
    }

    /**
     * @param  array<int, int|string>  $quantities  id del concepto => cantidad
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $quantities, array $extra = []): array
    {
        $lines = [];

        foreach ($quantities as $conceptId => $quantity) {
            $lines[] = ['charge_concept_id' => $conceptId, 'quantity' => $quantity];
        }

        return $extra + [
            'lines' => $lines,
            'payment_method' => 'Efectivo',
            'submission_token' => (string) Str::uuid(),
        ];
    }

    private function nothingWasCreated(): void
    {
        $this->assertSame(0, Receipt::query()->count());
        $this->assertSame(0, Charge::query()->count());
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('public-sales.create'))->assertRedirect('/login');
        $this->post(route('public-sales.store'), [])->assertRedirect('/login');
    }

    public function test_director_cashier_and_users_without_permission_get_forbidden(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $concept = $this->shirt();
        $users = [
            User::factory()->create()->assignRole('Directora'),
            User::factory()->create()->assignRole('Cajero'),
            $this->userWith(['payments.create', 'receipts.view', 'fees.manage']),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->get(route('public-sales.create'))->assertForbidden();
            $this->actingAs($user)->post(route('public-sales.store'), $this->payload([$concept->id => 1]))->assertForbidden();
        }

        $this->nothingWasCreated();
    }

    public function test_only_the_administrator_role_receives_the_sales_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(User::factory()->create()->assignRole('Administrador')->can('sales.create'));
        $this->assertFalse(User::factory()->create()->assignRole('Directora')->can('sales.create'));
        $this->assertFalse(User::factory()->create()->assignRole('Cajero')->can('sales.create'));
    }

    public function test_the_sale_form_lists_only_sellable_concepts_with_their_unit_price(): void
    {
        $admin = $this->administrator();
        $this->shirt('250.00', 'Camisa');
        ChargeConcept::factory()->other()->create(['name' => 'Sin precio']);
        ChargeConcept::factory()->other()->inactive()->create(['name' => 'Inactivo', 'public_price' => '10.00']);
        ChargeConcept::factory()->monthly()->create(['name' => 'Mensualidad']);

        $this->actingAs($admin)->get(route('public-sales.create'))
            ->assertOk()
            ->assertSee('Camisa')
            ->assertSee('L 250.00')
            ->assertSee('name="submission_token"', false)
            ->assertDontSee('Sin precio')
            ->assertDontSee('Inactivo')
            ->assertDontSee('Mensualidad');
    }

    public function test_the_receipts_list_offers_the_sale_button_only_with_the_permission(): void
    {
        $admin = $this->administrator();
        $viewer = $this->userWith(['receipts.view']);

        $this->actingAs($admin)->get(route('receipts.index'))->assertOk()->assertSee('Venta a consumidor final')->assertSee(route('public-sales.create'), false);
        $this->actingAs($viewer)->get(route('receipts.index'))->assertOk()->assertDontSee('Venta a consumidor final');
    }

    public function test_selling_two_shirts_issues_a_final_consumer_receipt_without_creating_a_student_or_enrollment(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt('250.00');

        $response = $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 2], ['payment_reference' => '  REF-1 ']));

        $receipt = Receipt::query()->firstOrFail();
        $response->assertRedirect(route('receipts.show', $receipt));

        $this->assertNull($receipt->student_id);
        $this->assertTrue($receipt->isFinalConsumer());
        $this->assertSame('Consumidor final', $receipt->student_name);
        $this->assertNull($receipt->student_dni);
        $this->assertSame('500.00', $receipt->total);
        $this->assertSame(1, $receipt->number);
        $this->assertSame('REF-1', $receipt->payment_reference);
        $this->assertSame($admin->id, $receipt->received_by);

        $charge = Charge::query()->firstOrFail();
        $this->assertNull($charge->student_id);
        $this->assertNull($charge->enrollment_id);
        $this->assertTrue($charge->isFinalConsumer());
        $this->assertSame(2, $charge->quantity);
        $this->assertSame('250.00', $charge->unit_price);
        $this->assertSame('500.00', $charge->amount);
        $this->assertSame('Camisa × 2', $charge->description);
        $this->assertSame($shirt->id, $charge->charge_concept_id);

        $payment = Payment::query()->firstOrFail();
        $this->assertSame($receipt->id, $payment->receipt_id);
        $this->assertSame($charge->id, $payment->charge_id);
        $this->assertSame('500.00', $payment->amount);
        $this->assertSame('0.00', $charge->fresh()->pendingTotal());

        $this->assertSame(0, Student::query()->count());
        $this->assertSame(0, Enrollment::query()->count());

        $this->actingAs($admin)->get(route('receipts.show', $receipt))
            ->assertOk()
            ->assertSee('Consumidor final')
            ->assertSee('Camisa × 2')
            ->assertSee('L 500.00')
            ->assertDontSee('Estado de cuenta');
    }

    public function test_the_buyer_name_is_printed_on_the_receipt_and_found_by_the_search(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();

        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1], ['buyer_name' => '  María López  ']));
        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1]));

        $named = Receipt::query()->orderBy('id')->firstOrFail();
        $this->assertSame('María López', $named->student_name);

        $this->actingAs($admin)->get(route('receipts.index', ['search' => 'López']))
            ->assertOk()->assertSee('María López')->assertDontSee('Consumidor final</td>', false);
        $this->actingAs($admin)->get(route('receipts.index', ['search' => 'Consumidor']))
            ->assertOk()->assertSee('Consumidor final')->assertDontSee('María López');
    }

    public function test_several_lines_are_summed_with_exact_decimals(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt('250.50', 'Camisa');
        $pants = $this->shirt('0.10', 'Pantalón');

        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$pants->id => 3, $shirt->id => 3]));

        $this->assertSame('751.80', Receipt::query()->firstOrFail()->total);
        $this->assertSame(2, Charge::query()->count());
        $this->assertSame(['0.30', '751.50'], Charge::query()->orderBy('amount')->pluck('amount')->all());
        $this->assertSame(2, Payment::query()->count());
    }

    public function test_the_price_sent_by_the_form_is_ignored(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt('250.00');
        $payload = $this->payload([$shirt->id => 2], ['unit_price' => '1.00', 'total' => '2.00']);
        $payload['lines'][0]['unit_price'] = '1.00';
        $payload['lines'][0]['amount'] = '1.00';

        $this->actingAs($admin)->post(route('public-sales.store'), $payload);

        $this->assertSame('500.00', Receipt::query()->firstOrFail()->total);
        $this->assertSame('250.00', Charge::query()->firstOrFail()->unit_price);
    }

    public function test_a_price_changed_later_does_not_alter_issued_sales(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt('250.00');
        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1]));

        $shirt->update(['public_price' => '300.00']);
        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1]));

        $this->assertSame(['250.00', '300.00'], Receipt::query()->orderBy('id')->pluck('total')->all());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsellableConcepts(): array
    {
        return ['sin precio' => ['no-price'], 'inactivo' => ['inactive'], 'no es tipo Otro' => ['monthly'], 'no existe' => ['missing']];
    }

    #[DataProvider('unsellableConcepts')]
    public function test_a_concept_that_cannot_be_sold_rejects_the_whole_sale(string $case): void
    {
        $admin = $this->administrator();
        $good = $this->shirt('100.00', 'Buena');
        $conceptId = match ($case) {
            'no-price' => ChargeConcept::factory()->other()->create()->id,
            'inactive' => ChargeConcept::factory()->other()->inactive()->create(['public_price' => '50.00'])->id,
            'monthly' => ChargeConcept::factory()->monthly()->create()->id,
            'missing' => 999999,
        };

        $this->actingAs($admin)->from(route('public-sales.create'))
            ->post(route('public-sales.store'), $this->payload([$good->id => 1, $conceptId => 1]))
            ->assertRedirect(route('public-sales.create'))
            ->assertSessionHasErrors('lines');

        $this->nothingWasCreated();
    }

    public function test_a_concept_deactivated_or_priced_down_to_nothing_cannot_be_sold(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();
        $shirt->update(['is_active' => false]);

        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1]))->assertSessionHasErrors('lines');

        $shirt->update(['is_active' => true, 'public_price' => null]);

        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1]))->assertSessionHasErrors('lines');
        $this->nothingWasCreated();
    }

    public function test_submitting_twice_with_the_same_token_returns_the_same_receipt(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();
        $payload = $this->payload([$shirt->id => 2]);

        $first = $this->actingAs($admin)->post(route('public-sales.store'), $payload);
        $second = $this->actingAs($admin)->post(route('public-sales.store'), $payload);

        $receipt = Receipt::query()->firstOrFail();
        $first->assertRedirect(route('receipts.show', $receipt));
        $second->assertRedirect(route('receipts.show', $receipt))->assertSessionHas('status', "Esta venta ya estaba registrada. Recibo n.º {$receipt->number}.");
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, Charge::query()->count());
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_a_token_already_used_by_a_student_receipt_is_rejected(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();
        $studentReceipt = Receipt::factory()->create();

        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1], ['submission_token' => $studentReceipt->submission_token]))
            ->assertSessionHasErrors('submission_token');

        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(0, Charge::query()->count());
    }

    /**
     * @return array<string, array{callable(int): array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        $line = fn (int $id, mixed $quantity): array => ['charge_concept_id' => $id, 'quantity' => $quantity];

        return [
            'sin líneas' => [fn (int $id): array => ['lines' => []], 'lines'],
            'más de 10 líneas' => [fn (int $id): array => ['lines' => array_fill(0, 11, $line($id, 1))], 'lines'],
            'concepto repetido' => [fn (int $id): array => ['lines' => [$line($id, 1), $line($id, 2)]], 'lines.1.charge_concept_id'],
            'cantidad cero' => [fn (int $id): array => ['lines' => [$line($id, 0)]], 'lines.0.quantity'],
            'cantidad 1000' => [fn (int $id): array => ['lines' => [$line($id, 1000)]], 'lines.0.quantity'],
            'cantidad decimal' => [fn (int $id): array => ['lines' => [$line($id, '1.5')]], 'lines.0.quantity'],
            'cantidad texto' => [fn (int $id): array => ['lines' => [$line($id, 'abc')]], 'lines.0.quantity'],
            'cantidad vacía con concepto' => [fn (int $id): array => ['lines' => [$line($id, '')]], 'lines.0.quantity'],
            'concepto vacío con cantidad' => [fn (int $id): array => ['lines' => [$line(0, 2)]], 'lines.0.charge_concept_id'],
            'forma de pago inválida' => [fn (int $id): array => ['payment_method' => 'Cheque'], 'payment_method'],
            'sin forma de pago' => [fn (int $id): array => ['payment_method' => ''], 'payment_method'],
            'token inválido' => [fn (int $id): array => ['submission_token' => 'no-es-uuid'], 'submission_token'],
            'sin token' => [fn (int $id): array => ['submission_token' => ''], 'submission_token'],
            'nombre largo' => [fn (int $id): array => ['buyer_name' => str_repeat('a', 256)], 'buyer_name'],
            'referencia larga' => [fn (int $id): array => ['payment_reference' => str_repeat('a', 101)], 'payment_reference'],
        ];
    }

    /**
     * @param  callable(int): array<string, mixed>  $override
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_data_is_rejected_and_nothing_is_created(callable $override, string $errorKey): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();
        $payload = array_replace($this->payload([$shirt->id => 1]), $override($shirt->id));

        $this->actingAs($admin)->post(route('public-sales.store'), $payload)->assertSessionHasErrors($errorKey);

        $this->nothingWasCreated();
    }

    public function test_ten_lines_and_blank_rows_are_accepted(): void
    {
        $admin = $this->administrator();
        $quantities = [];

        foreach (range(1, 10) as $number) {
            $quantities[$this->shirt('10.00', "Artículo {$number}")->id] = 1;
        }

        $payload = $this->payload($quantities);
        $payload['lines'][] = ['charge_concept_id' => '', 'quantity' => ''];

        $this->actingAs($admin)->post(route('public-sales.store'), $payload)->assertSessionHasNoErrors();

        $this->assertSame('100.00', Receipt::query()->firstOrFail()->total);
        $this->assertSame(10, Charge::query()->count());
    }

    public function test_a_line_total_above_the_maximum_is_rejected_without_creating_anything(): void
    {
        $admin = $this->administrator();
        $expensive = $this->shirt('99999999.99', 'Caro');

        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$expensive->id => 2]))->assertSessionHasErrors('lines');

        $this->nothingWasCreated();
    }

    public function test_voiding_a_sale_voids_its_charges_with_the_same_reason_date_and_author(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();
        $pants = $this->shirt('100.00', 'Pantalón');
        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1, $pants->id => 2]));
        $receipt = Receipt::query()->firstOrFail();
        $other = User::factory()->create()->assignRole('Administrador');

        $this->actingAs($other)->get(route('receipts.void.form', $receipt))
            ->assertOk()->assertSee('Cliente')->assertSee('también se anulan');
        $this->actingAs($other)->patch(route('receipts.void', $receipt), ['void_reason' => 'Error de digitación'])->assertRedirect(route('receipts.show', $receipt));

        $receipt = $receipt->fresh();
        $this->assertTrue($receipt->isVoided());

        $charges = Charge::query()->get();
        $this->assertCount(2, $charges);

        foreach ($charges as $charge) {
            $this->assertTrue($charge->isVoided());
            $this->assertSame('Error de digitación', $charge->void_reason);
            $this->assertSame($other->id, $charge->voided_by);
            $this->assertTrue($receipt->voided_at->equalTo($charge->voided_at));
            $this->assertSame('0.00', $charge->pendingTotal());
        }

        $this->actingAs($other)->get(route('receipts.show', $receipt))->assertOk()->assertSee('ANULADO')->assertDontSee('Estado de cuenta');
    }

    public function test_voiding_a_student_receipt_keeps_its_charges_pending_as_before(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->create(['amount' => '100.00']);
        $receipt = Receipt::factory()->paying([[$charge, '100.00']])->create();

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => 'Error'])->assertRedirect();

        $this->assertTrue($receipt->fresh()->isVoided());
        $this->assertFalse($charge->fresh()->isVoided());
        $this->assertSame('100.00', $charge->fresh()->pendingTotal());
    }

    public function test_a_final_consumer_charge_cannot_be_voided_through_the_student_charge_flow(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();
        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1]));
        $charge = Charge::query()->firstOrFail();

        $this->actingAs($admin)->get(route('charges.void.form', $charge))->assertNotFound();
        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => 'x'])->assertNotFound();
        $this->assertFalse($charge->fresh()->isVoided());
    }

    public function test_the_receipt_print_report_lists_final_consumer_sales(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();
        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1], ['buyer_name' => 'Pedro Pérez']));
        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 1]));

        $this->actingAs($admin)->get(route('receipts.report'))->assertOk()->assertSee('Pedro Pérez')->assertSee('Consumidor final');
    }

    public function test_income_reports_and_the_dashboard_include_sales_but_balances_exclude_them(): void
    {
        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        $shirt = $this->shirt('250.00', 'Camisa');
        Charge::factory()->create([
            'enrollment_id' => $scenario['enrollment']->id,
            'charge_concept_id' => $scenario['concepts']['enrollment']->id,
            'description' => 'Matrícula 2027',
            'amount' => '500.00',
        ]);

        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 2]));

        $reports = app(FinancialReports::class);
        $summary = app(DashboardSummary::class);
        $day = Carbon::parse('2027-03-15');
        $month = [Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31')];

        $daily = $reports->dailyIncome($day);
        $this->assertSame('500.00', $daily['total']);
        $this->assertSame(1, $daily['count']);
        $this->assertSame('Consumidor final', $daily['receipts'][0]['student']);
        $this->assertStringContainsString('Camisa', $daily['receipts'][0]['concepts']);

        $period = $reports->periodIncome(...$month);
        $this->assertSame('500.00', $period['total']);
        $this->assertSame(1, $period['receiptCount']);

        $concepts = $reports->conceptIncome(...$month);
        $this->assertSame('500.00', $concepts['total']);
        $this->assertSame(['Camisa'], array_column($concepts['rows'], 'name'));
        $this->assertSame(['500.00'], array_column($concepts['rows'], 'amount'));

        $this->actingAs($admin)->get(route('reports.daily', ['date' => '2027-03-15']))->assertOk()->assertSee('Consumidor final')->assertSee('Camisa');

        $this->assertSame('500.00', $summary->collectedToday());
        $this->assertSame('500.00', $summary->collectedThisMonth());

        // Saldos: solo el cargo de la matrícula (500.00); la venta no suma.
        $this->assertSame('500.00', $summary->outstandingBalance());

        $pending = $reports->pendingBalances($scenario['year']);
        $this->assertSame(['students' => 1, 'amount' => '500.00', 'paid' => '0.00', 'balance' => '500.00'], $pending['totals']);
        $this->assertSame([], $pending['unassigned']['students']);

        $matrix = $reports->gradeMatrix($scenario['year'], $scenario['grade']->id);
        $this->assertCount(1, $matrix['rows']);
        $this->assertSame('500.00', $matrix['rows'][0]['pending']);

        $this->actingAs($admin)->get(route('reports.pending', ['year' => $scenario['year']->id]))->assertOk()->assertDontSee('Camisa');
    }

    public function test_an_unpaid_final_consumer_charge_never_counts_as_pending(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $concept = $this->shirt();
        Charge::factory()->create(['student_id' => null, 'charge_concept_id' => $concept->id, 'quantity' => 1, 'unit_price' => '75.00', 'amount' => '75.00']);

        $this->assertSame('0.00', app(DashboardSummary::class)->outstandingBalance());
        $this->assertSame(0, app(FinancialReports::class)->pendingBalances($year)['totals']['students']);
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }

    public function test_student_payments_are_unchanged_and_have_no_payer_or_quantity(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = Charge::factory()->create(['student_id' => $student->id, 'amount' => '120.00']);

        $this->actingAs($admin)->post(route('students.payments.store', $student), [
            'lines' => [$charge->id => ['selected' => '1', 'amount' => '120.00']],
            'payment_method' => 'Efectivo',
            'submission_token' => (string) Str::uuid(),
        ])->assertRedirect();

        $receipt = Receipt::query()->firstOrFail();
        $this->assertSame($student->id, $receipt->student_id);
        $this->assertFalse($receipt->isFinalConsumer());
        $this->assertNull($receipt->payer_name);
        $this->assertNull($charge->fresh()->quantity);
        $this->assertNull($charge->fresh()->unit_price);
        $this->assertSame('0.00', $charge->fresh()->pendingTotal());
    }

    public function test_database_rejects_a_student_less_charge_with_an_enrollment(): void
    {
        $scenario = $this->billingScenario();
        $user = User::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('charges')->insert([
            'student_id' => null,
            'enrollment_id' => $scenario['enrollment']->id,
            'charge_concept_id' => $scenario['concepts']['enrollment']->id,
            'description' => 'Inválido',
            'amount' => '10.00',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function incoherentChargeColumns(): array
    {
        return [
            'monto distinto de cantidad por precio' => [['amount' => '499.00', 'quantity' => 2, 'unit_price' => '250.00']],
            'cantidad sin precio' => [['amount' => '250.00', 'quantity' => 1, 'unit_price' => null]],
            'precio sin cantidad' => [['amount' => '250.00', 'quantity' => null, 'unit_price' => '250.00']],
            'cantidad cero' => [['amount' => '250.00', 'quantity' => 0, 'unit_price' => '250.00']],
            'cantidad 1000' => [['amount' => '250000.00', 'quantity' => 1000, 'unit_price' => '250.00']],
            'precio cero' => [['amount' => '0.01', 'quantity' => 1, 'unit_price' => '0.00']],
        ];
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    #[DataProvider('incoherentChargeColumns')]
    public function test_database_rejects_incoherent_quantity_and_unit_price(array $columns): void
    {
        $concept = $this->shirt();
        $user = User::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('charges')->insert($columns + [
            'student_id' => null,
            'enrollment_id' => null,
            'charge_concept_id' => $concept->id,
            'description' => 'Inválido',
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_database_accepts_a_coherent_final_consumer_charge_and_a_student_charge_without_quantity(): void
    {
        $concept = $this->shirt();
        $user = User::factory()->create();
        $student = Student::factory()->create();
        $base = ['charge_concept_id' => $concept->id, 'description' => 'Válido', 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()];

        DB::table('charges')->insert($base + ['student_id' => null, 'amount' => '500.00', 'quantity' => 2, 'unit_price' => '250.00']);
        DB::table('charges')->insert($base + ['student_id' => $student->id, 'amount' => '33.33']);

        $this->assertSame(2, Charge::query()->count());
    }

    public function test_database_rejects_a_public_price_on_a_concept_that_is_not_other_or_not_positive(): void
    {
        $monthly = ChargeConcept::factory()->monthly()->create();

        try {
            DB::table('charge_concepts')->where('id', $monthly->id)->update(['public_price' => '10.00']);
            $this->fail('Un concepto Mensualidad no puede tener precio de venta al público.');
        } catch (QueryException) {
            $this->assertNull($monthly->fresh()->public_price);
        }

        $this->expectException(QueryException::class);
        ChargeConcept::factory()->other()->create(['public_price' => '0.00']);
    }

    public function test_final_consumer_charges_and_receipts_cannot_be_edited_or_deleted(): void
    {
        $admin = $this->administrator();
        $shirt = $this->shirt();
        $this->actingAs($admin)->post(route('public-sales.store'), $this->payload([$shirt->id => 2]));
        $charge = Charge::query()->firstOrFail();
        $receipt = Receipt::query()->firstOrFail();

        foreach ([
            fn () => $charge->forceFill(['quantity' => 5])->save(),
            fn () => $charge->forceFill(['unit_price' => '1.00'])->save(),
            fn () => $charge->forceFill(['student_id' => Student::factory()->create()->id])->save(),
            fn () => $receipt->forceFill(['payer_name' => 'Otro'])->save(),
            fn () => $receipt->forceFill(['student_id' => Student::factory()->create()->id])->save(),
            fn () => $charge->delete(),
            fn () => $receipt->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Se esperaba una LogicException.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertNull($charge->fresh()->student_id);
        $this->assertSame(2, $charge->fresh()->quantity);
    }

    public function test_the_public_sale_scope_only_returns_active_other_concepts_with_a_price(): void
    {
        $sellable = $this->shirt();
        ChargeConcept::factory()->other()->create();
        ChargeConcept::factory()->other()->inactive()->create(['public_price' => '5.00']);
        ChargeConcept::factory()->books()->create();

        $this->assertSame([$sellable->id], ChargeConcept::query()->forPublicSale()->pluck('id')->all());
        $this->assertSame(ChargeConceptKind::Other, $sellable->kind);
    }

    public function test_charge_concept_form_sets_changes_and_removes_the_public_price(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post(route('charge-concepts.store'), ['name' => 'Uniforme', 'kind' => 'Otro', 'public_price' => '350.5'])->assertRedirect(route('charge-concepts.index'));
        $concept = ChargeConcept::query()->where('name', 'Uniforme')->firstOrFail();
        $this->assertSame('350.50', $concept->public_price);

        $this->actingAs($admin)->get(route('charge-concepts.index'))->assertOk()->assertSee('L 350.50');
        $this->actingAs($admin)->get(route('charge-concepts.edit', $concept))->assertOk()->assertSee('name="public_price"', false)->assertSee('350.50');

        $this->actingAs($admin)->put(route('charge-concepts.update', $concept), ['name' => 'Uniforme', 'public_price' => '400'])->assertRedirect();
        $this->assertSame('400.00', $concept->fresh()->public_price);

        $this->actingAs($admin)->put(route('charge-concepts.update', $concept), ['name' => 'Uniforme completo'])->assertRedirect();
        $this->assertSame('400.00', $concept->fresh()->public_price);

        $this->actingAs($admin)->put(route('charge-concepts.update', $concept), ['name' => 'Uniforme completo', 'public_price' => ''])->assertRedirect();
        $this->assertNull($concept->fresh()->public_price);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPublicPrices(): array
    {
        return [['0'], ['-5'], ['abc'], ['10.999'], ['100000000']];
    }

    #[DataProvider('invalidPublicPrices')]
    public function test_charge_concept_form_rejects_invalid_public_prices(string $price): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post(route('charge-concepts.store'), ['name' => 'Uniforme', 'kind' => 'Otro', 'public_price' => $price])->assertSessionHasErrors('public_price');

        $this->assertSame(0, ChargeConcept::query()->count());
    }

    public function test_the_public_price_is_only_allowed_for_concepts_of_kind_other(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post(route('charge-concepts.store'), ['name' => 'Libros', 'kind' => 'Libros', 'public_price' => '10.00'])->assertSessionHasErrors('public_price');
        $this->assertSame(0, ChargeConcept::query()->count());

        $monthly = ChargeConcept::factory()->monthly()->create();
        $this->actingAs($admin)->put(route('charge-concepts.update', $monthly), ['name' => $monthly->name, 'public_price' => '10.00'])->assertSessionHasErrors('public_price');
        $this->assertNull($monthly->fresh()->public_price);

        $this->actingAs($admin)->get(route('charge-concepts.edit', $monthly))->assertOk()->assertDontSee('name="public_price"', false);
    }
}
