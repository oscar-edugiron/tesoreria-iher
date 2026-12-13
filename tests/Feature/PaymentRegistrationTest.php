<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class PaymentRegistrationTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    /**
     * @param  array<int, string>  $lines  id del cargo => monto
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $lines, array $extra = []): array
    {
        $mapped = [];

        foreach ($lines as $chargeId => $amount) {
            $mapped[$chargeId] = ['selected' => '1', 'amount' => $amount];
        }

        return array_merge([
            'lines' => $mapped,
            'payment_method' => 'Efectivo',
            'submission_token' => (string) Str::uuid(),
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function pay(User $user, Student $student, array $data): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('students.payments.create', $student))
            ->post(route('students.payments.store', $student), $data);
    }

    private function charge(Student $student, string $amount = '500.00', string $description = 'Uniforme'): Charge
    {
        return Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => $amount, 'description' => $description]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $student = Student::factory()->create();

        $this->get("/students/{$student->id}/payments/create")->assertRedirect('/login');
        $this->post("/students/{$student->id}/payments", [])->assertRedirect('/login');
        $this->assertSame(0, Receipt::count());
    }

    public function test_users_without_permission_get_forbidden(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            $this->actingAs($user)->get(route('students.payments.create', $student))->assertForbidden();
            $this->actingAs($user)->post(route('students.payments.store', $student), $this->payload([$charge->id => '500.00']))->assertForbidden();
        }

        $this->assertSame(0, Receipt::count());
    }

    public function test_viewing_receipts_alone_does_not_allow_collecting(): void
    {
        $user = $this->userWith(['receipts.view', 'charges.view']);
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        $this->actingAs($user)->get(route('students.payments.create', $student))->assertForbidden();
        $this->actingAs($user)->post(route('students.payments.store', $student), $this->payload([$charge->id => '500.00']))->assertForbidden();
        $this->assertSame(0, Receipt::count());
    }

    public function test_payments_create_permission_alone_can_collect(): void
    {
        $user = $this->userWith(['payments.create']);
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        $this->actingAs($user)->get(route('students.payments.create', $student))->assertOk();
        $this->pay($user, $student, $this->payload([$charge->id => '500.00']))->assertRedirect(route('receipts.show', Receipt::firstOrFail()));
    }

    public function test_inactive_account_cannot_collect(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student);
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->get(route('students.payments.create', $student))->assertRedirect('/login');
        $this->actingAs($admin)->post(route('students.payments.store', $student), $this->payload([$charge->id => '500.00']))->assertRedirect('/login');
        $this->assertSame(0, Receipt::count());
    }

    public function test_nonexistent_student_gives_404(): void
    {
        $this->actingAs($this->administrator())->get('/students/999/payments/create')->assertNotFound();
    }

    public function test_form_lists_pending_charges_with_prefilled_amounts(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['first_names' => 'María Elena', 'last_names' => 'López Pineda']);
        $partial = $this->charge($student, '800.00', 'Cobro parcial');
        $untouched = $this->charge($student, '120.50', 'Cobro intacto');
        $paid = $this->charge($student, '60.00', 'Cobro saldado');
        $voided = Charge::factory()->other()->voided()->create(['student_id' => $student->id, 'description' => 'Cobro anulado', 'amount' => '70.00']);
        $foreign = Charge::factory()->other()->create(['description' => 'Cobro ajeno']);
        Receipt::factory()->paying([[$partial, '500.00']])->create();
        Receipt::factory()->paying([[$paid, '60.00']])->create();
        Receipt::factory()->voided()->paying([[$untouched, '20.00']])->create();

        $this->actingAs($admin)->get(route('students.payments.create', $student))->assertOk()
            ->assertSee('Cobrar | Tesorería IHER')
            ->assertSee('María Elena')
            ->assertSee('Cobro parcial')
            ->assertSee('Cobro intacto')
            ->assertDontSee('Cobro saldado')
            ->assertDontSee('Cobro anulado')
            ->assertDontSee('Cobro ajeno')
            ->assertSee('name="lines['.$partial->id.'][selected]"', false)
            ->assertSee('name="lines['.$partial->id.'][amount]"', false)
            ->assertSee('value="300.00"', false)
            ->assertSee('value="120.50"', false)
            ->assertSee('name="submission_token"', false)
            ->assertSee('name="payment_method"', false)
            ->assertSee('<option value="Efectivo"', false)
            ->assertDontSee('Depósito bancario')
            ->assertDontSee('Transferencia')
            ->assertSee('name="payment_reference"', false)
            ->assertSee('Registrar pago')
            ->assertDontSee('name="lines['.$paid->id.']', false)
            ->assertDontSee('name="lines['.$voided->id.']', false)
            ->assertDontSee('name="lines['.$foreign->id.']', false);
    }

    public function test_form_generates_a_fresh_uuid_each_time(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $this->charge($student);

        $tokens = [];

        foreach ([1, 2] as $ignored) {
            $html = $this->actingAs($admin)->get(route('students.payments.create', $student))->assertOk()->getContent();
            preg_match('/name="submission_token" value="([^"]+)"/', $html, $match);
            $tokens[] = $match[1] ?? '';
        }

        $this->assertTrue(Str::isUuid($tokens[0]));
        $this->assertTrue(Str::isUuid($tokens[1]));
        $this->assertNotSame($tokens[0], $tokens[1]);
    }

    public function test_form_uses_the_account_order(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']));
        $this->charge($s['student'], '10.00', 'Cobro suelto');

        $this->actingAs($admin)->get(route('students.payments.create', $s['student']))->assertOk()
            ->assertSeeInOrder(['Matrícula', 'Libros', 'Mensualidad de febrero 2027', 'Mensualidad de marzo 2027', 'Mensualidad de noviembre 2027', 'Cobro suelto']);
    }

    public function test_form_without_pending_charges_shows_a_notice_and_no_form(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $paid = $this->charge($student, '60.00');
        Receipt::factory()->paying([[$paid, '60.00']])->create();

        $this->actingAs($admin)->get(route('students.payments.create', $student))->assertOk()
            ->assertSee('El estudiante no tiene cargos pendientes.')
            ->assertDontSee('Registrar pago')
            ->assertDontSee('name="submission_token"', false);
    }

    public function test_a_student_with_a_withdrawn_enrollment_can_be_charged(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $enrollment = Enrollment::factory()->withdrawn()->create(['student_id' => $student->id]);
        $charge = Charge::factory()->monthly(3)->create(['student_id' => $student->id, 'enrollment_id' => $enrollment->id, 'amount' => '800.00']);

        $this->actingAs($admin)->get(route('students.payments.create', $student))->assertOk()->assertSee('Registrar pago');
        $this->pay($admin, $student, $this->payload([$charge->id => '800.00']))->assertRedirect();
        $this->assertSame(1, Receipt::count());
    }

    public function test_full_payment_of_one_charge_issues_a_receipt(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00', 'Uniforme de gala');

        $response = $this->pay($admin, $student, $this->payload([$charge->id => '500.00'], ['payment_reference' => 'DEP-123']));

        $receipt = Receipt::firstOrFail();
        $response->assertRedirect(route('receipts.show', $receipt))->assertSessionHas('status', 'Pago registrado. Recibo n.º 1.');
        $this->assertSame(1, $receipt->number);
        $this->assertSame('500.00', $receipt->total);
        $this->assertSame($student->id, $receipt->student_id);
        $this->assertSame('Emitido', $receipt->status->value);
        $this->assertSame('Efectivo', $receipt->payment_method->value);
        $this->assertSame('DEP-123', $receipt->payment_reference);
        $this->assertNull($receipt->voided_at);
        $payment = $receipt->payments()->firstOrFail();
        $this->assertSame($charge->id, $payment->charge_id);
        $this->assertSame('500.00', $payment->amount);
        $this->assertSame('Uniforme de gala', $payment->description);
        $this->assertSame('0.00', $charge->fresh()->pendingTotal());
    }

    public function test_several_charges_in_one_receipt_with_an_exact_total(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $a = $this->charge($student, '1250.50', 'A');
        $b = $this->charge($student, '500.00', 'B');
        $c = $this->charge($student, '0.30', 'C');

        $this->pay($admin, $student, $this->payload([$a->id => '1250.50', $b->id => '200.25', $c->id => '0.30']))->assertRedirect();

        $receipt = Receipt::firstOrFail();
        $this->assertSame('1451.05', $receipt->total);
        $this->assertSame(3, $receipt->payments()->count());
        $this->assertSame('299.75', $b->fresh()->pendingTotal());
    }

    public function test_partial_monthly_payment_then_the_rest_in_another_receipt(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $march = Charge::factory()->monthly(3)->create(['student_id' => $s['student']->id, 'enrollment_id' => $s['enrollment']->id, 'amount' => '800.00']);

        $this->pay($admin, $s['student'], $this->payload([$march->id => '300.00']))->assertRedirect();
        $this->assertSame('500.00', $march->fresh()->pendingTotal());

        $this->pay($admin, $s['student'], $this->payload([$march->id => '500.00']))->assertRedirect();
        $this->assertSame('0.00', $march->fresh()->pendingTotal());
        $this->assertSame([1, 2], Receipt::orderBy('number')->pluck('number')->all());

        $this->pay($admin, $s['student'], $this->payload([$march->id => '0.01']))
            ->assertSessionHasErrors(["lines.{$march->id}.amount" => 'El monto no puede superar lo pendiente (L 0.00).']);
        $this->assertSame(2, Receipt::count());
    }

    public function test_monthly_payments_in_any_order_and_in_advance(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $november = Charge::factory()->monthly(11)->create(['student_id' => $s['student']->id, 'enrollment_id' => $s['enrollment']->id, 'amount' => '800.00']);
        $february = Charge::factory()->monthly(2)->create(['student_id' => $s['student']->id, 'enrollment_id' => $s['enrollment']->id, 'amount' => '800.00']);

        $this->pay($admin, $s['student'], $this->payload([$november->id => '800.00']))->assertRedirect();

        $this->assertSame('0.00', $november->fresh()->pendingTotal());
        $this->assertSame('800.00', $february->fresh()->pendingTotal());
    }

    public function test_unselected_rows_are_ignored_even_with_amounts(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $selected = $this->charge($student, '100.00');
        $ignored = $this->charge($student, '100.00');
        $data = $this->payload([$selected->id => '100.00']);
        $data['lines'][$ignored->id] = ['amount' => '99999.00'];
        $data['lines'][$ignored->id + 1000] = ['selected' => '0', 'amount' => 'abc'];

        $this->pay($admin, $student, $data)->assertRedirect();

        $this->assertSame('100.00', Receipt::firstOrFail()->total);
        $this->assertSame(1, Payment::count());
        $this->assertSame('100.00', $ignored->fresh()->pendingTotal());
    }

    public function test_at_least_one_charge_must_be_selected(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        $this->pay($admin, $student, $this->payload([], ['lines' => []]))->assertSessionHasErrors(['lines' => 'Seleccione al menos un cargo.']);
        $data = $this->payload([]);
        unset($data['lines']);
        $this->pay($admin, $student, $data)->assertSessionHasErrors(['lines' => 'Seleccione al menos un cargo.']);
        $this->pay($admin, $student, $this->payload([], ['lines' => [$charge->id => ['amount' => '500.00']]]))
            ->assertSessionHasErrors(['lines' => 'Seleccione al menos un cargo.']);
        $this->pay($admin, $student, $this->payload([], ['lines' => 'texto']))->assertSessionHasErrors('lines');
        $this->assertSame(0, Receipt::count());
    }

    public function test_invalid_amounts_are_rejected_and_nothing_is_created(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');

        $cases = [
            '' => 'El monto es obligatorio.',
            '0' => 'El monto debe ser mayor que cero.',
            '0.00' => 'El monto debe ser mayor que cero.',
            '-5' => 'El monto debe ser mayor que cero.',
            '10.001' => 'El monto debe tener como máximo 2 decimales.',
            'abc' => 'El monto debe ser un número.',
            '500.01' => 'El monto no puede superar lo pendiente (L 500.00).',
            '1e3' => 'El monto debe tener como máximo 2 decimales.',
        ];

        foreach ($cases as $amount => $message) {
            $this->pay($admin, $student, $this->payload([$charge->id => (string) $amount]))
                ->assertSessionHasErrors(["lines.{$charge->id}.amount" => $message]);
        }

        $this->assertSame(0, Receipt::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_an_array_amount_is_rejected(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        $this->pay($admin, $student, $this->payload([$charge->id => ['1']]))->assertSessionHasErrors("lines.{$charge->id}.amount");
        $this->assertSame(0, Receipt::count());
    }

    public function test_other_students_nonexistent_or_voided_charges_are_rejected_generically(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $mine = $this->charge($student, '100.00');
        $foreign = Charge::factory()->other()->create(['description' => 'Secreto ajeno', 'amount' => '100.00']);
        $voided = Charge::factory()->other()->voided()->create(['student_id' => $student->id, 'amount' => '100.00']);

        foreach ([$foreign->id, 999999, $voided->id] as $badId) {
            $response = $this->pay($admin, $student, $this->payload([$mine->id => '100.00', $badId => '10.00']));
            $response->assertSessionHasErrors(['lines' => 'Seleccione cargos válidos.']);
            $this->assertStringNotContainsString('Secreto ajeno', json_encode(session('errors')?->getBag('default')->all()) ?: '');
        }

        $this->assertSame(0, Receipt::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_non_canonical_charge_ids_are_rejected(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student, '100.00');

        $data = $this->payload([]);
        $data['lines'] = ['0'.$charge->id => ['selected' => '1', 'amount' => '10.00'], 'abc' => ['selected' => '1', 'amount' => '10.00']];

        $this->pay($admin, $student, $data)->assertSessionHasErrors(['lines' => 'Seleccione cargos válidos.']);
        $this->assertSame(0, Receipt::count());
    }

    public function test_payment_method_is_required_and_must_be_known(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_method' => 'Cheque']))->assertSessionHasErrors('payment_method');
        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_method' => '']))->assertSessionHasErrors('payment_method');
        $data = $this->payload([$charge->id => '10.00']);
        unset($data['payment_method']);
        $this->pay($admin, $student, $data)->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Receipt::count());

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_method' => 'Efectivo']))->assertSessionHasNoErrors();

        $this->assertSame(['Efectivo'], Receipt::orderBy('number')->get()->map(fn (Receipt $r): string => $r->payment_method->value)->all());
    }

    #[DataProvider('discontinuedPaymentMethods')]
    public function test_only_cash_is_accepted_as_payment_method(string $method): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_method' => $method]))
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Receipt::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function discontinuedPaymentMethods(): array
    {
        return [
            'transferencia' => ['Transferencia'],
            'deposito bancario' => ['Depósito bancario'],
        ];
    }

    public function test_reference_is_optional_trimmed_and_limited(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertSessionHasNoErrors();
        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_reference' => '   ']))->assertSessionHasNoErrors();
        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_reference' => '  REF 9  ']))->assertSessionHasNoErrors();
        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_reference' => str_repeat('a', 100)]))->assertSessionHasNoErrors();

        $this->assertSame([null, null, 'REF 9', str_repeat('a', 100)], Receipt::orderBy('number')->pluck('payment_reference')->all());

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_reference' => str_repeat('a', 101)]))->assertSessionHasErrors('payment_reference');
        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['payment_reference' => ['x']]))->assertSessionHasErrors('payment_reference');
        $this->assertSame(4, Receipt::count());
    }

    public function test_submission_token_is_required_and_must_be_a_uuid(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00'], ['submission_token' => 'no-es-uuid']))->assertSessionHasErrors('submission_token');
        $data = $this->payload([$charge->id => '10.00']);
        unset($data['submission_token']);
        $this->pay($admin, $student, $data)->assertSessionHasErrors('submission_token');
        $this->assertSame(0, Receipt::count());
    }

    public function test_decimal_amounts_are_exact(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $a = $this->charge($student, '0.10');
        $b = $this->charge($student, '0.20');

        $this->pay($admin, $student, $this->payload([$a->id => '0.10', $b->id => '0.20']))->assertRedirect();
        $this->assertSame('0.30', Receipt::firstOrFail()->total);

        $hundred = $this->charge($student, '100.00');

        foreach (['33.33', '33.33', '33.34'] as $amount) {
            $this->pay($admin, $student, $this->payload([$hundred->id => $amount]))->assertSessionHasNoErrors();
        }

        $this->assertSame('0.00', $hundred->fresh()->pendingTotal());
        $this->assertSame('100.00', $hundred->fresh()->paidTotal());
    }

    public function test_receipt_copies_name_and_dni_and_does_not_change_afterwards(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['first_names' => 'María Elena', 'last_names' => 'López Pineda', 'dni' => '0601199001234']);
        $concept = ChargeConcept::factory()->other()->create(['name' => 'Constancia']);
        $charge = Charge::factory()->create(['student_id' => $student->id, 'charge_concept_id' => $concept->id, 'description' => 'Constancia de estudios', 'amount' => '50.00']);

        $this->pay($admin, $student, $this->payload([$charge->id => '50.00']))->assertRedirect();

        $student->update(['first_names' => 'Otra', 'last_names' => 'Persona', 'dni' => null]);
        $concept->update(['name' => 'Renombrado']);
        DB::table('charges')->where('id', $charge->id)->update(['description' => 'Descripción nueva']);

        $receipt = Receipt::firstOrFail();
        $this->assertSame('María Elena López Pineda', $receipt->student_name);
        $this->assertSame('0601199001234', $receipt->student_dni);
        $this->assertSame('Constancia de estudios', $receipt->payments()->firstOrFail()->description);
    }

    public function test_receipt_without_dni_stores_null(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->withoutDni()->create();
        $charge = $this->charge($student);

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertRedirect();

        $this->assertNull(Receipt::firstOrFail()->student_dni);
    }

    public function test_receipt_records_who_collected_and_when(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 14:35:20', 'America/Tegucigalpa'));
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student);

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertRedirect();

        $receipt = Receipt::firstOrFail();
        $this->assertSame($admin->id, $receipt->received_by);
        $this->assertSame('2026-11-15 14:35:20', $receipt->issued_at->format('Y-m-d H:i:s'));
    }

    public function test_input_is_kept_after_a_validation_error(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $a = $this->charge($student, '500.00', 'Cobro A');
        $b = $this->charge($student, '700.00', 'Cobro B');
        $token = (string) Str::uuid();

        $this->actingAs($admin)->from(route('students.payments.create', $student))
            ->post(route('students.payments.store', $student), $this->payload([$a->id => '9999.00'], ['payment_method' => 'Efectivo', 'payment_reference' => 'TR-77', 'submission_token' => $token]))
            ->assertRedirect(route('students.payments.create', $student));

        $this->actingAs($admin)->get(route('students.payments.create', $student))->assertOk()
            ->assertSee('El monto no puede superar lo pendiente (L 500.00).')
            ->assertSee('value="9999.00"', false)
            ->assertSee('value="TR-77"', false)
            ->assertSee('<option value="Efectivo" selected>', false)
            ->assertSee('value="700.00"', false);
        $this->assertSame(0, Receipt::count());
        $this->assertNotNull($b);
    }

    public function test_mass_assignment_of_extra_fields_is_ignored(): void
    {
        $admin = $this->administrator();
        $other = User::factory()->create();
        $student = Student::factory()->create();
        $otherStudent = Student::factory()->create();
        $charge = $this->charge($student, '500.00');

        $this->pay($admin, $student, $this->payload([$charge->id => '100.00'], [
            'number' => 777, 'total' => '9999.00', 'status' => 'Anulado', 'received_by' => $other->id,
            'student_id' => $otherStudent->id, 'issued_at' => '2000-01-01 00:00:00', 'voided_by' => $other->id,
            'void_reason' => 'x', 'voided_at' => '2000-01-01 00:00:00', 'student_name' => 'Falso', 'student_dni' => '1',
        ]))->assertRedirect();

        $receipt = Receipt::firstOrFail();
        $this->assertSame(1, $receipt->number);
        $this->assertSame('100.00', $receipt->total);
        $this->assertSame('Emitido', $receipt->status->value);
        $this->assertSame($admin->id, $receipt->received_by);
        $this->assertSame($student->id, $receipt->student_id);
        $this->assertNotSame('2000-01-01', $receipt->issued_at->format('Y-m-d'));
        $this->assertNull($receipt->voided_by);
        $this->assertNull($receipt->void_reason);
        $this->assertSame($student->first_names.' '.$student->last_names, $receipt->student_name);
    }

    public function test_numbering_starts_at_one_and_is_consecutive(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');

        foreach ([1, 2, 3] as $expected) {
            $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertSessionHas('status', "Pago registrado. Recibo n.º {$expected}.");
        }

        $this->assertSame([1, 2, 3], Receipt::orderBy('id')->pluck('number')->all());
    }

    public function test_a_rejected_payment_does_not_consume_a_number(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertRedirect();
        $this->pay($admin, $student, $this->payload([$charge->id => '99999.00']))->assertSessionHasErrors();
        $this->pay($admin, $student, $this->payload([$charge->id => 'abc']))->assertSessionHasErrors();
        $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertSessionHas('status', 'Pago registrado. Recibo n.º 2.');

        $this->assertSame([1, 2], Receipt::orderBy('number')->pluck('number')->all());
        $this->assertSame(2, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_a_voided_receipt_keeps_its_number_and_the_next_one_continues(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');

        $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertRedirect();
        $first = Receipt::firstOrFail();
        $this->actingAs($admin)->patch(route('receipts.void', $first), ['void_reason' => 'Error'])->assertRedirect();
        $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertSessionHas('status', 'Pago registrado. Recibo n.º 2.');

        $this->assertSame(1, $first->fresh()->number);
        $this->assertSame([1, 2], Receipt::orderBy('number')->pluck('number')->all());
    }

    public function test_resubmitting_the_same_token_does_not_charge_twice(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');
        $data = $this->payload([$charge->id => '500.00']);

        $this->pay($admin, $student, $data)->assertRedirect();
        $first = Receipt::firstOrFail();

        $this->pay($admin, $student, $data)
            ->assertRedirect(route('receipts.show', $first))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Receipt::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame('0.00', $charge->fresh()->pendingTotal());
    }

    public function test_a_token_belonging_to_another_student_gives_a_generic_error(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $other = Student::factory()->create();
        $mine = $this->charge($student, '500.00');
        $theirs = $this->charge($other, '500.00');
        $token = (string) Str::uuid();

        $this->pay($admin, $other, $this->payload([$theirs->id => '500.00'], ['submission_token' => $token]))->assertRedirect();
        $response = $this->pay($admin, $student, $this->payload([$mine->id => '500.00'], ['submission_token' => $token]));

        $response->assertSessionHasErrors('submission_token');
        $this->assertSame(1, Receipt::count());
        $this->assertSame('500.00', $mine->fresh()->pendingTotal());
    }

    public function test_receipts_and_payments_have_no_delete_or_edit_routes(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = $this->charge($student);
        $this->pay($admin, $student, $this->payload([$charge->id => '10.00']))->assertRedirect();
        $receipt = Receipt::firstOrFail();
        $payment = Payment::firstOrFail();

        $this->actingAs($admin)->delete("/receipts/{$receipt->id}")->assertStatus(405);
        $this->actingAs($admin)->put("/receipts/{$receipt->id}", ['total' => '1.00'])->assertStatus(405);
        $this->actingAs($admin)->patch("/receipts/{$receipt->id}", ['total' => '1.00'])->assertStatus(405);
        $this->actingAs($admin)->get("/receipts/{$receipt->id}/edit")->assertNotFound();
        $this->actingAs($admin)->delete("/students/{$student->id}/payments/{$payment->id}")->assertStatus(404);
        $this->actingAs($admin)->delete("/students/{$student->id}/payments")->assertStatus(405);
        $this->actingAs($admin)->delete("/payments/{$payment->id}")->assertStatus(404);
        $this->actingAs($admin)->put("/payments/{$payment->id}", ['amount' => '1.00'])->assertStatus(404);
        $this->actingAs($admin)->get("/payments/{$payment->id}/edit")->assertNotFound();
        $this->assertSame('10.00', $payment->fresh()->amount);
        $this->assertSame('10.00', $receipt->fresh()->total);
    }

    public function test_collect_links_depend_on_permission(): void
    {
        $student = Student::factory()->create();
        $this->charge($student);

        $viewer = $this->userWith(['students.view', 'charges.view']);
        $this->actingAs($viewer)->get(route('students.show', $student))->assertOk()
            ->assertDontSee(route('students.payments.create', $student), false);
        $this->actingAs($viewer)->get(route('students.account', $student))->assertOk()
            ->assertDontSee(route('students.payments.create', $student), false);

        $cashier = $this->userWith(['students.view', 'charges.view', 'payments.create']);
        $this->actingAs($cashier)->get(route('students.show', $student))->assertOk()
            ->assertSee('Cobrar')
            ->assertSee(route('students.payments.create', $student), false);
        $this->actingAs($cashier)->get(route('students.account', $student))->assertOk()
            ->assertSee(route('students.payments.create', $student), false);
    }

    public function test_dashboard_link_to_receipts_depends_on_permission(): void
    {
        $this->actingAs($this->userWith(['dashboard.view']))->get(route('dashboard'))->assertOk()
            ->assertDontSee(route('receipts.index'), false);
        $this->actingAs($this->userWith(['dashboard.view', 'receipts.view']))->get(route('dashboard'))->assertOk()
            ->assertSee('Recibos')
            ->assertSee(route('receipts.index'), false);
    }
}
