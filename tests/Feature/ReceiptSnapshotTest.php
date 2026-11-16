<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class ReceiptSnapshotTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_receipt_keeps_the_names_of_who_collected_and_who_voided_even_after_renames(): void
    {
        $cashier = $this->userWith(['payments.create', 'receipts.view']);
        $cashier->forceFill(['name' => 'Carla Cobradora'])->save();
        $voider = $this->administrator();
        $voider->forceFill(['name' => 'Ana Anuladora'])->save();
        $charge = Charge::factory()->other()->create(['amount' => '500.00']);

        $this->actingAs($cashier)->post(route('students.payments.store', $charge->student_id), [
            'lines' => [$charge->id => ['selected' => '1', 'amount' => '500.00']],
            'payment_method' => 'Efectivo',
            'submission_token' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        $receipt = Receipt::firstOrFail();
        $this->assertSame('Carla Cobradora', $receipt->received_by_name);
        $this->assertNull($receipt->voided_by_name);

        $this->actingAs($voider)->patch(route('receipts.void', $receipt), ['void_reason' => 'Error de caja'])->assertSessionHasNoErrors();

        $this->assertSame('Ana Anuladora', $receipt->fresh()->voided_by_name);

        $cashier->forceFill(['name' => 'Nombre Nuevo Cajera'])->save();
        $voider->forceFill(['name' => 'Nombre Nuevo Admin'])->save();

        $viewer = User::factory()->create()->assignRole('Administrador');

        $this->actingAs($viewer)->get(route('receipts.show', $receipt))->assertOk()
            ->assertSee('Carla Cobradora')
            ->assertSee('Ana Anuladora')
            ->assertDontSee('Nombre Nuevo Cajera')
            ->assertDontSee('Nombre Nuevo Admin');
    }

    public function test_factory_copies_the_user_names(): void
    {
        $collector = User::factory()->create(['name' => 'Copia Cobra']);
        $voider = User::factory()->create(['name' => 'Copia Anula']);

        $issued = Receipt::factory()->create(['received_by' => $collector->id]);
        $voided = Receipt::factory()->voided()->create(['received_by' => $collector->id, 'voided_by' => $voider->id]);

        $this->assertSame('Copia Cobra', $issued->received_by_name);
        $this->assertNull($issued->voided_by_name);
        $this->assertSame('Copia Anula', $voided->voided_by_name);
    }
}
