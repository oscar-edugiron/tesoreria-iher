<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReceiptDatabaseTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function receiptRow(array $overrides = []): array
    {
        return array_merge([
            'number' => 500 + random_int(1, 100000),
            'student_id' => Student::factory()->create()->id,
            'student_name' => 'Nombre Copiado',
            'student_dni' => null,
            'issued_at' => now(),
            'total' => '100.00',
            'payment_method' => 'Efectivo',
            'payment_reference' => null,
            'received_by' => User::factory()->create()->id,
            'received_by_name' => 'Cobrador Copiado',
            'status' => 'Emitido',
            'voided_at' => null,
            'voided_by' => null,
            'voided_by_name' => null,
            'void_reason' => null,
            'submission_token' => (string) Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }

    public function test_enums_have_the_expected_values(): void
    {
        $this->assertSame('Emitido', ReceiptStatus::Issued->value);
        $this->assertSame('Anulado', ReceiptStatus::Voided->value);
        $this->assertSame('Efectivo', PaymentMethod::Cash->value);
        $this->assertSame('Depósito bancario', PaymentMethod::BankDeposit->value);
        $this->assertSame('Transferencia', PaymentMethod::Transfer->value);
    }

    public function test_counter_table_starts_with_a_single_row_at_zero(): void
    {
        $this->assertSame(1, DB::table('receipt_counters')->count());
        $this->assertSame(0, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_the_counter_table_only_accepts_the_single_row(): void
    {
        $this->expectException(QueryException::class);

        DB::table('receipt_counters')->insert(['id' => 2, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_valid_row_is_accepted(): void
    {
        DB::table('receipts')->insert($this->receiptRow());
        DB::table('receipts')->insert($this->receiptRow(['status' => 'Anulado', 'voided_at' => now(), 'voided_by' => User::factory()->create()->id, 'voided_by_name' => 'Anulador', 'void_reason' => 'x']));

        $this->assertSame(2, Receipt::count());
    }

    public function test_the_database_rejects_invalid_receipts(): void
    {
        $user = User::factory()->create()->id;
        $invalid = [
            'zero total' => ['total' => '0.00'],
            'negative total' => ['total' => '-1.00'],
            'unknown status' => ['status' => 'Pendiente'],
            'unknown method' => ['payment_method' => 'Cheque'],
            'issued with void data' => ['void_reason' => 'x'],
            'issued with voided_at' => ['voided_at' => now()],
            'issued with voided_by' => ['voided_by' => $user],
            'issued with voided_by_name' => ['voided_by_name' => 'Alguien'],
            'voided without data' => ['status' => 'Anulado'],
            'voided without reason' => ['status' => 'Anulado', 'voided_at' => now(), 'voided_by' => $user, 'voided_by_name' => 'Alguien'],
            'voided without who' => ['status' => 'Anulado', 'voided_at' => now(), 'voided_by_name' => 'Alguien', 'void_reason' => 'x'],
            'voided without who name' => ['status' => 'Anulado', 'voided_at' => now(), 'voided_by' => $user, 'void_reason' => 'x'],
            'voided without when' => ['status' => 'Anulado', 'voided_by' => $user, 'voided_by_name' => 'Alguien', 'void_reason' => 'x'],
            'no collector name' => ['received_by_name' => null],
        ];

        foreach ($invalid as $label => $overrides) {
            try {
                DB::table('receipts')->insert($this->receiptRow($overrides));
                $this->fail("La base aceptó un recibo inválido: {$label}.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, Receipt::count());
    }

    public function test_the_database_rejects_a_duplicate_number_or_token(): void
    {
        $row = $this->receiptRow(['number' => 4000]);
        DB::table('receipts')->insert($row);

        foreach ([['number' => 4000], ['submission_token' => $row['submission_token']]] as $overrides) {
            try {
                DB::table('receipts')->insert($this->receiptRow($overrides));
                $this->fail('La base aceptó un duplicado.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, Receipt::count());
    }

    public function test_the_database_rejects_invalid_payments(): void
    {
        $receipt = Receipt::factory()->create();
        $charge = Charge::factory()->other()->create();
        $row = ['receipt_id' => $receipt->id, 'charge_id' => $charge->id, 'description' => 'x', 'created_at' => now(), 'updated_at' => now()];

        foreach (['0.00', '-5.00'] as $amount) {
            try {
                DB::table('payments')->insert($row + ['amount' => $amount]);
                $this->fail('La base aceptó un monto inválido.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        DB::table('payments')->insert($row + ['amount' => '10.00']);

        try {
            DB::table('payments')->insert($row + ['amount' => '20.00']);
            $this->fail('La base aceptó el mismo cargo dos veces en un recibo.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(1, Payment::count());
    }

    public function test_a_receipt_with_payments_cannot_be_deleted(): void
    {
        $charge = Charge::factory()->other()->create();
        $receipt = Receipt::factory()->paying([[$charge, '10.00']])->create();

        $this->expectException(QueryException::class);

        try {
            DB::table('receipts')->where('id', $receipt->id)->delete();
        } finally {
            $this->assertSame(1, Receipt::count());
        }
    }

    public function test_a_charge_with_payments_cannot_be_deleted(): void
    {
        $charge = Charge::factory()->other()->create();
        Receipt::factory()->paying([[$charge, '10.00']])->create();

        $this->expectException(QueryException::class);

        try {
            DB::table('charges')->where('id', $charge->id)->delete();
        } finally {
            $this->assertSame(1, Charge::count());
        }
    }

    public function test_a_student_with_receipts_cannot_be_deleted(): void
    {
        $receipt = Receipt::factory()->create();

        $this->expectException(QueryException::class);

        try {
            $receipt->student->delete();
        } finally {
            $this->assertSame(1, Student::count());
        }
    }

    public function test_a_user_who_collected_or_voided_cannot_be_deleted(): void
    {
        $receipt = Receipt::factory()->voided()->create();

        foreach ([$receipt->receiver, $receipt->voider] as $user) {
            try {
                $user->delete();
                $this->fail('Se pudo borrar un usuario con recibos.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_models_expose_relations_casts_and_accessors(): void
    {
        $charge = Charge::factory()->other()->create(['amount' => '1250.50']);
        $receipt = Receipt::factory()->paying([[$charge, '1250.50']])->create(['number' => 15]);
        $voided = Receipt::factory()->voided()->create();

        $this->assertSame(ReceiptStatus::Issued, $receipt->status);
        $this->assertSame(PaymentMethod::Cash, $receipt->payment_method);
        $this->assertFalse($receipt->isVoided());
        $this->assertTrue($voided->isVoided());
        $this->assertSame('1250.50', $receipt->total);
        $this->assertSame('L 1,250.50', $receipt->formatted_total);
        $this->assertSame('000015', $receipt->formatted_number);
        $this->assertInstanceOf(Student::class, $receipt->student);
        $this->assertInstanceOf(User::class, $receipt->receiver);
        $this->assertInstanceOf(User::class, $voided->voider);
        $payment = $receipt->payments->firstOrFail();
        $this->assertSame('L 1,250.50', $payment->formatted_amount);
        $this->assertSame($receipt->id, $payment->receipt->id);
        $this->assertSame($charge->id, $payment->charge->id);
        $this->assertSame([$payment->id], $charge->payments->pluck('id')->all());
        $this->assertSame([$receipt->id], $receipt->student->receipts->pluck('id')->all());
        $this->assertSame(0, Receipt::factory()->create()->payments()->count());
    }

    public function test_factory_numbers_never_collide_with_the_counter(): void
    {
        $a = Receipt::factory()->create();
        $b = Receipt::factory()->create();

        $this->assertSame($a->number + 1, $b->number);
        $this->assertSame($b->number, (int) DB::table('receipt_counters')->value('last_number'));
    }
}
