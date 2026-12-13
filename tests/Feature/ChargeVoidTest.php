<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class ChargeVoidTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $charge = Charge::factory()->other()->create();

        $this->get("/charges/{$charge->id}/void")->assertRedirect('/login');
        $this->patch("/charges/{$charge->id}/void")->assertRedirect('/login');
        $this->assertFalse($charge->fresh()->isVoided());
    }

    public function test_users_without_permission_get_forbidden(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $charge = Charge::factory()->other()->create();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            $this->actingAs($user)->get(route('charges.void.form', $charge))->assertForbidden();
            $this->actingAs($user)->patch(route('charges.void', $charge), ['void_reason' => 'x'])->assertForbidden();
        }

        $this->assertFalse($charge->fresh()->isVoided());
    }

    public function test_view_or_create_permission_alone_cannot_void(): void
    {
        $charge = Charge::factory()->other()->create();

        foreach ([['charges.view'], ['charges.view', 'charges.create']] as $permissions) {
            $user = $this->userWith($permissions);

            $this->actingAs($user)->get(route('charges.void.form', $charge))->assertForbidden();
            $this->actingAs($user)->patch(route('charges.void', $charge), ['void_reason' => 'Error'])->assertForbidden();
        }

        $this->assertFalse($charge->fresh()->isVoided());
    }

    public function test_inactive_account_cannot_void(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => 'Error'])->assertRedirect('/login');
        $this->assertFalse($charge->fresh()->isVoided());
    }

    public function test_confirmation_page_shows_the_charge(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create(['description' => 'Uniforme de gala', 'amount' => '1250.00']);

        $this->actingAs($admin)->get(route('charges.void.form', $charge))->assertOk()
            ->assertSee('Anular cargo | Tesorería IHER')
            ->assertSee($charge->student->first_names)
            ->assertSee('Uniforme de gala')
            ->assertSee('L 1,250.00')
            ->assertSee('name="void_reason"', false)
            ->assertSee('Cancelar')
            ->assertSee(route('charges.void', $charge), false)
            ->assertSee(route('students.account', $charge->student), false);
    }

    public function test_administrator_voids_a_charge_recording_who_when_and_why(): void
    {
        Carbon::setTestNow('2026-11-15 10:30:00');
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create();

        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => '  Monto equivocado  '])
            ->assertRedirect(route('students.account', $charge->student))
            ->assertSessionHas('status', 'Cargo anulado correctamente.');

        $fresh = $charge->fresh();
        $this->assertTrue($fresh->isVoided());
        $this->assertSame($admin->id, $fresh->voided_by);
        $this->assertSame('Monto equivocado', $fresh->void_reason);
        $this->assertSame('2026-11-15 10:30:00', $fresh->voided_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, Charge::count());
        Carbon::setTestNow();
    }

    public function test_reason_is_required_and_limited(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create();

        $this->actingAs($admin)->patch(route('charges.void', $charge), [])->assertSessionHasErrors(['void_reason' => 'El motivo es obligatorio.']);
        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => '   '])->assertSessionHasErrors('void_reason');
        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => str_repeat('a', 256)])->assertSessionHasErrors(['void_reason' => 'El motivo no puede superar los 255 caracteres.']);
        $this->assertFalse($charge->fresh()->isVoided());
    }

    public function test_voiding_twice_is_rejected_and_keeps_the_first_record(): void
    {
        $admin = $this->administrator();
        $second = User::factory()->create()->assignRole('Administrador');
        $charge = Charge::factory()->other()->create();

        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => 'Primero']);
        $this->actingAs($second)->patch(route('charges.void', $charge), ['void_reason' => 'Segundo'])
            ->assertRedirect(route('students.account', $charge->student))
            ->assertSessionHasErrors(['charge' => 'El cargo ya está anulado.']);

        $fresh = $charge->fresh();
        $this->assertSame('Primero', $fresh->void_reason);
        $this->assertSame($admin->id, $fresh->voided_by);
    }

    public function test_confirmation_page_of_a_voided_charge_redirects_with_an_error(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->voided()->create();

        $this->actingAs($admin)->get(route('charges.void.form', $charge))
            ->assertRedirect(route('students.account', $charge->student))
            ->assertSessionHasErrors(['charge' => 'El cargo ya está anulado.']);
    }

    public function test_a_voided_charge_cannot_be_reactivated_or_edited(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->voided()->create(['amount' => '10.00']);

        foreach (['put', 'patch', 'post'] as $method) {
            $this->actingAs($admin)->{$method}("/charges/{$charge->id}", ['amount' => '99.00', 'voided_at' => null])->assertNotFound();
        }

        $this->assertTrue($charge->fresh()->isVoided());
        $this->assertSame('10.00', $charge->fresh()->amount);
    }

    public function test_no_delete_or_edit_routes_exist_for_charges(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create();

        $this->actingAs($admin)->delete("/charges/{$charge->id}")->assertNotFound();
        $this->actingAs($admin)->delete("/charges/{$charge->id}/void")->assertStatus(405);
        $this->actingAs($admin)->get("/charges/{$charge->id}/edit")->assertNotFound();
        $this->actingAs($admin)->get("/charges/{$charge->id}")->assertNotFound();
        $this->assertSame(1, Charge::count());

        foreach (app('router')->getRoutes() as $route) {
            if (preg_match('#(^|/)charges(/|$)#', $route->uri()) === 1) {
                $this->assertNotContains('DELETE', $route->methods());
                $this->assertNotContains('PUT', $route->methods());
            }
        }
    }

    public function test_nonexistent_charge_gives_404(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/charges/999/void')->assertNotFound();
        $this->actingAs($admin)->patch('/charges/999/void', ['void_reason' => 'x'])->assertNotFound();
    }

    public function test_extra_fields_are_ignored_when_voiding(): void
    {
        $admin = $this->administrator();
        $other = User::factory()->create();
        $charge = Charge::factory()->other()->create(['amount' => '10.00']);

        $this->actingAs($admin)->patch(route('charges.void', $charge), [
            'void_reason' => 'Error', 'voided_by' => $other->id, 'amount' => '99.00', 'voided_at' => '2000-01-01 00:00:00',
        ]);

        $fresh = $charge->fresh();
        $this->assertSame($admin->id, $fresh->voided_by);
        $this->assertSame('10.00', $fresh->amount);
        $this->assertNotSame('2000-01-01', $fresh->voided_at->format('Y-m-d'));
    }

    public function test_has_active_payments_only_counts_payments_in_issued_receipts(): void
    {
        $charge = Charge::factory()->other()->create(['amount' => '100.00']);
        $this->assertFalse($charge->hasActivePayments());

        Receipt::factory()->voided()->paying([[$charge, '40.00']])->create();
        $this->assertFalse($charge->fresh()->hasActivePayments());

        Receipt::factory()->paying([[$charge, '40.00']])->create();
        $this->assertTrue($charge->fresh()->hasActivePayments());
    }

    public function test_a_charge_with_active_payments_cannot_be_voided(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create(['amount' => '100.00']);
        Receipt::factory()->paying([[$charge, '40.00']])->create();

        $this->actingAs($admin)->get(route('charges.void.form', $charge))
            ->assertRedirect(route('students.account', $charge->student))
            ->assertSessionHasErrors(['charge' => 'No se puede anular un cargo que tiene pagos.']);
        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => 'Error'])
            ->assertRedirect(route('students.account', $charge->student))
            ->assertSessionHasErrors(['charge' => 'No se puede anular un cargo que tiene pagos.']);

        $this->assertFalse($charge->fresh()->isVoided());
    }

    public function test_a_charge_can_be_voided_once_all_its_receipts_are_voided(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create(['amount' => '100.00']);
        $receipt = Receipt::factory()->paying([[$charge, '40.00']])->create();

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => 'Error de caja'])->assertRedirect();
        $this->actingAs($admin)->get(route('charges.void.form', $charge))->assertOk();
        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => 'Cobro equivocado'])->assertSessionHasNoErrors();

        $this->assertTrue($charge->fresh()->isVoided());
        $this->assertSame(1, Payment::count());
    }
}
