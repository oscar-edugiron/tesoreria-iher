<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class ReceiptVoidTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $receipt = Receipt::factory()->create();

        $this->get("/receipts/{$receipt->id}/void")->assertRedirect('/login');
        $this->patch("/receipts/{$receipt->id}/void", ['void_reason' => 'x'])->assertRedirect('/login');
        $this->assertFalse($receipt->fresh()->isVoided());
    }

    public function test_director_and_cashier_get_forbidden(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $receipt = Receipt::factory()->create();

        foreach (['Directora', 'Cajero'] as $role) {
            $user = User::factory()->create()->assignRole($role);

            $this->actingAs($user)->get(route('receipts.void.form', $receipt))->assertForbidden();
            $this->actingAs($user)->patch(route('receipts.void', $receipt), ['void_reason' => 'x'])->assertForbidden();
        }

        $this->assertFalse($receipt->fresh()->isVoided());
    }

    public function test_collecting_or_viewing_without_void_permission_cannot_void(): void
    {
        $receipt = Receipt::factory()->create();
        $user = $this->userWith(['payments.create', 'receipts.view', 'charges.void']);

        $this->actingAs($user)->get(route('receipts.void.form', $receipt))->assertForbidden();
        $this->actingAs($user)->patch(route('receipts.void', $receipt), ['void_reason' => 'Error'])->assertForbidden();
        $this->assertFalse($receipt->fresh()->isVoided());
    }

    public function test_inactive_account_cannot_void(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => 'Error'])->assertRedirect('/login');
        $this->assertFalse($receipt->fresh()->isVoided());
    }

    public function test_nonexistent_receipt_gives_404(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/receipts/999/void')->assertNotFound();
        $this->actingAs($admin)->patch('/receipts/999/void', ['void_reason' => 'x'])->assertNotFound();
    }

    public function test_confirmation_page_shows_the_receipt_and_the_warning(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create(['number' => 15, 'student_name' => 'María Elena López', 'total' => '1250.00', 'payment_method' => 'Transferencia']);

        $this->actingAs($admin)->get(route('receipts.void.form', $receipt))->assertOk()
            ->assertSee('Anular recibo | Tesorería IHER')
            ->assertSee('000015')
            ->assertSee('María Elena López')
            ->assertSee('L 1,250.00')
            ->assertSee('Transferencia')
            ->assertSee('Al anular, los cargos de este recibo volverán a quedar pendientes. El número no se reutiliza.')
            ->assertSee('name="void_reason"', false)
            ->assertSee(route('receipts.void', $receipt), false)
            ->assertSee('Cancelar')
            ->assertSee(route('receipts.show', $receipt), false);
    }

    public function test_administrator_voids_a_receipt_recording_who_when_and_why(): void
    {
        $this->travelTo(Carbon::parse('2026-11-16 10:20:30', 'America/Tegucigalpa'));
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create(['amount' => '500.00']);
        $receipt = Receipt::factory()->paying([[$charge, '500.00']])->create(['number' => 15]);

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => '  Monto equivocado  '])
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertSessionHas('status', 'Recibo anulado correctamente.');

        $fresh = $receipt->fresh();
        $this->assertTrue($fresh->isVoided());
        $this->assertSame('Anulado', $fresh->status->value);
        $this->assertSame($admin->id, $fresh->voided_by);
        $this->assertSame('Monto equivocado', $fresh->void_reason);
        $this->assertSame('2026-11-16 10:20:30', $fresh->voided_at->format('Y-m-d H:i:s'));
        $this->assertSame(15, $fresh->number);
        $this->assertSame('500.00', $fresh->total);
    }

    public function test_reason_is_required_and_limited(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create();

        foreach ([null, '', '   ', str_repeat('a', 256), ['x']] as $reason) {
            $this->actingAs($admin)->from(route('receipts.void.form', $receipt))
                ->patch(route('receipts.void', $receipt), ['void_reason' => $reason])
                ->assertRedirect(route('receipts.void.form', $receipt))
                ->assertSessionHasErrors('void_reason');
        }

        $this->assertFalse($receipt->fresh()->isVoided());
        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => str_repeat('a', 255)])->assertSessionHasNoErrors();
        $this->assertTrue($receipt->fresh()->isVoided());
    }

    public function test_charges_become_pending_again_and_can_be_collected_in_another_receipt(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create(['amount' => '500.00']);
        $receipt = Receipt::factory()->paying([[$charge, '500.00']])->create();
        $this->assertSame('0.00', $charge->fresh()->pendingTotal());

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => 'Error de caja'])->assertRedirect();

        $this->assertSame('500.00', $charge->fresh()->pendingTotal());
        $this->assertSame('0.00', $charge->fresh()->paidTotal());

        $this->actingAs($admin)->post(route('students.payments.store', $charge->student), [
            'lines' => [$charge->id => ['selected' => '1', 'amount' => '500.00']],
            'payment_method' => 'Efectivo',
            'submission_token' => (string) Str::uuid(),
        ])->assertRedirect();

        $this->assertSame('0.00', $charge->fresh()->pendingTotal());
        $this->assertSame(2, Receipt::count());
    }

    public function test_voiding_twice_is_rejected_and_keeps_the_first_record(): void
    {
        $admin = $this->administrator();
        $second = User::factory()->create()->assignRole('Administrador');
        $receipt = Receipt::factory()->create();

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => 'Primera'])->assertRedirect();
        $first = $receipt->fresh();

        $this->actingAs($second)->patch(route('receipts.void', $receipt), ['void_reason' => 'Segunda'])
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertSessionHasErrors(['receipt' => 'El recibo ya está anulado.']);

        $fresh = $receipt->fresh();
        $this->assertSame('Primera', $fresh->void_reason);
        $this->assertSame($admin->id, $fresh->voided_by);
        $this->assertEquals($first->voided_at, $fresh->voided_at);
    }

    public function test_confirmation_page_of_a_voided_receipt_redirects_with_an_error(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->voided()->create();

        $this->actingAs($admin)->get(route('receipts.void.form', $receipt))
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertSessionHasErrors(['receipt' => 'El recibo ya está anulado.']);
        $this->actingAs($admin)->followingRedirects()->get(route('receipts.void.form', $receipt))
            ->assertSee('El recibo ya está anulado.')
            ->assertSee('ANULADO');
    }

    public function test_payments_remain_after_voiding_and_the_receipt_cannot_be_reactivated(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create(['amount' => '500.00']);
        $receipt = Receipt::factory()->paying([[$charge, '300.00']])->create();
        $paymentId = $receipt->payments()->firstOrFail()->id;

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => 'Error'])->assertRedirect();

        $this->assertSame(1, Payment::count());
        $this->assertSame('300.00', Payment::findOrFail($paymentId)->amount);
        $this->assertSame($receipt->id, Payment::findOrFail($paymentId)->receipt_id);
        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['status' => 'Emitido', 'void_reason' => 'Reactivar'])->assertSessionHasErrors('receipt');
        $this->assertTrue($receipt->fresh()->isVoided());
        $this->actingAs($admin)->patch("/receipts/{$receipt->id}/reactivate")->assertNotFound();
    }

    public function test_the_page_shows_the_voided_stamp_after_voiding(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create(['student_name' => 'Cliente Prueba']);

        $this->actingAs($admin)->followingRedirects()->patch(route('receipts.void', $receipt), ['void_reason' => 'Duplicado'])
            ->assertOk()
            ->assertSee('ANULADO')
            ->assertSee('Duplicado')
            ->assertSee('Recibo anulado correctamente.')
            ->assertSee($admin->name)
            ->assertSee('Cliente Prueba');
    }

    public function test_extra_fields_are_ignored_when_voiding(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create(['total' => '10.00']);
        $other = User::factory()->create();

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), [
            'void_reason' => 'Error', 'voided_by' => $other->id, 'voided_at' => '2000-01-01 00:00:00',
            'total' => '999.00', 'number' => 5000, 'student_name' => 'Falso',
        ])->assertRedirect();

        $fresh = $receipt->fresh();
        $this->assertSame($admin->id, $fresh->voided_by);
        $this->assertSame('10.00', $fresh->total);
        $this->assertNotSame(5000, $fresh->number);
        $this->assertNotSame('Falso', $fresh->student_name);
        $this->assertNotSame('2000-01-01', $fresh->voided_at->format('Y-m-d'));
    }
}
