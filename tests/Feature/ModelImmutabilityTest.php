<?php

namespace Tests\Feature;

use App\Enums\ReceiptStatus;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ModelImmutabilityTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function payment(): Payment
    {
        $charge = Charge::factory()->other()->create(['amount' => '100.00']);
        Receipt::factory()->paying([[$charge, '50.00']])->create();

        return Payment::firstOrFail();
    }

    public function test_a_payment_cannot_be_updated_or_deleted(): void
    {
        $payment = $this->payment();

        try {
            $payment->update(['description' => 'Otra']);
            $this->fail('Se pudo actualizar un pago.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('pagos', $exception->getMessage());
        }

        try {
            $payment->delete();
            $this->fail('Se pudo eliminar un pago.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('pagos', $exception->getMessage());
        }

        $this->assertSame(1, Payment::count());
        $this->assertNotSame('Otra', $payment->fresh()->description);
    }

    public function test_a_receipt_cannot_be_deleted(): void
    {
        $receipt = Receipt::factory()->create();

        $this->expectException(LogicException::class);

        try {
            $receipt->delete();
        } finally {
            $this->assertSame(1, Receipt::count());
        }
    }

    public function test_a_charge_cannot_be_deleted(): void
    {
        $charge = Charge::factory()->other()->create();

        $this->expectException(LogicException::class);

        try {
            $charge->delete();
        } finally {
            $this->assertSame(1, Charge::count());
        }
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function forbiddenReceiptChanges(): array
    {
        return [
            'number' => ['number', 99999],
            'student' => ['student_name', 'Otro Nombre'],
            'dni' => ['student_dni', '0000000000000'],
            'total' => ['total', '1.00'],
            'issued_at' => ['issued_at', '2000-01-01 00:00:00'],
            'payment method' => ['payment_method', 'Transferencia'],
            'reference' => ['payment_reference', 'X'],
            'collector' => ['received_by_name', 'Otro Cobrador'],
            'token' => ['submission_token', '11111111-1111-4111-8111-111111111111'],
        ];
    }

    #[DataProvider('forbiddenReceiptChanges')]
    public function test_a_receipt_cannot_change_anything_but_its_voiding(string $attribute, mixed $value): void
    {
        $receipt = Receipt::factory()->create();
        $before = DB::table('receipts')->where('id', $receipt->id)->first();

        try {
            if ($attribute === 'payment_method') {
                // Solo existe Efectivo en el enum; se asigna el valor crudo para simular un cambio en la base.
                $receipt->setRawAttributes([...$receipt->getAttributes(), $attribute => $value]);
                $receipt->save();
            } else {
                $receipt->forceFill([$attribute => $value])->save();
            }
            $this->fail("Se pudo modificar {$attribute} de un recibo.");
        } catch (LogicException $exception) {
            $this->assertStringContainsString($attribute, $exception->getMessage());
        }

        $this->assertEquals($before, DB::table('receipts')->where('id', $receipt->id)->first());
    }

    public function test_a_receipt_can_be_voided_once_and_only_once(): void
    {
        $user = User::factory()->create();
        $receipt = Receipt::factory()->create();

        $receipt->forceFill([
            'status' => ReceiptStatus::Voided,
            'voided_at' => now(),
            'voided_by' => $user->id,
            'voided_by_name' => $user->name,
            'void_reason' => 'Error',
        ])->save();

        $this->assertTrue($receipt->fresh()->isVoided());

        $again = Receipt::findOrFail($receipt->id);
        $this->expectException(LogicException::class);
        $again->forceFill(['void_reason' => 'Cambiado'])->save();
    }

    public function test_a_voided_receipt_cannot_be_updated_in_any_way(): void
    {
        $receipt = Receipt::factory()->voided()->create();

        $this->expectException(LogicException::class);

        $receipt->forceFill(['status' => ReceiptStatus::Issued, 'voided_at' => null, 'voided_by' => null, 'voided_by_name' => null, 'void_reason' => null])->save();
    }

    public function test_factories_and_touching_still_work(): void
    {
        $this->assertTrue(Receipt::factory()->voided()->create()->isVoided());
        $this->assertTrue(Charge::factory()->other()->voided()->create()->isVoided());
        $receipt = Receipt::factory()->create();
        $receipt->touch();
        $this->assertFalse($receipt->fresh()->isVoided());
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function forbiddenChargeChanges(): array
    {
        return [
            'amount' => ['amount', '1.00'],
            'description' => ['description', 'Otra descripción'],
            'student' => ['student_id', 999999],
            'concept' => ['charge_concept_id', 999999],
            'month' => ['month', 5],
            'creator' => ['created_by', 999999],
            'token' => ['submission_token', '11111111-1111-4111-8111-111111111111'],
        ];
    }

    #[DataProvider('forbiddenChargeChanges')]
    public function test_a_charge_cannot_change_anything_but_its_voiding(string $attribute, mixed $value): void
    {
        $charge = Charge::factory()->other()->create();

        try {
            $charge->forceFill([$attribute => $value])->save();
            $this->fail("Se pudo modificar {$attribute} de un cargo.");
        } catch (LogicException $exception) {
            $this->assertStringContainsString($attribute, $exception->getMessage());
        }
    }

    public function test_a_charge_can_be_voided_once_and_only_once(): void
    {
        $user = User::factory()->create();
        $charge = Charge::factory()->other()->create();

        $charge->forceFill(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => 'Error'])->save();

        $this->assertTrue($charge->fresh()->isVoided());

        $this->expectException(LogicException::class);
        Charge::findOrFail($charge->id)->forceFill(['void_reason' => 'Cambiado'])->save();
    }
}
