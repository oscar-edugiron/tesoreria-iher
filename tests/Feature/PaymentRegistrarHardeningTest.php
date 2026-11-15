<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Charge;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\PaymentRegistrar;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class PaymentRegistrarHardeningTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  array<int, string>  $amounts
     */
    private function register(Student $student, array $amounts): Receipt
    {
        return app(PaymentRegistrar::class)->register(
            $student,
            $amounts,
            PaymentMethod::Cash,
            null,
            (string) Str::uuid(),
            User::factory()->create(),
        );
    }

    private function charge(Student $student, string $amount): Charge
    {
        return Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => $amount]);
    }

    /**
     * @return array<string, mixed>
     */
    private function lineError(callable $action): array
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        $this->fail('Se esperaba un error de validación.');
    }

    public function test_the_paid_sum_query_carries_a_locking_clause(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');
        $queries = [];

        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->register($student, [$charge->id => '100.00']);

        $sums = array_values(array_filter($queries, fn (string $sql): bool => str_contains(strtolower($sql), 'sum(') && str_contains($sql, '`payments`')));

        $this->assertCount(1, $sums);
        $this->assertMatchesRegularExpression('/ for (update|share)$/', trim($sums[0]));
        $this->assertStringContainsString('`receipts`', $sums[0]);
    }

    public function test_the_active_payments_check_used_when_voiding_a_charge_carries_a_locking_clause(): void
    {
        $this->actingAsAdministratorVoidsChargeAndCollectsQueries($queries);

        $checks = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, '`payments`') && str_contains($sql, '`receipts`')));

        $this->assertNotEmpty($checks);
        $this->assertMatchesRegularExpression('/ for (update|share)$/', trim($checks[0]));
    }

    /**
     * @param  list<string>|null  $queries
     */
    private function actingAsAdministratorVoidsChargeAndCollectsQueries(?array &$queries): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('Administrador');
        $charge = Charge::factory()->other()->create();
        $queries = [];

        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => 'Error'])->assertSessionHasNoErrors();
        $this->assertTrue($charge->fresh()->isVoided());
    }

    public function test_the_paid_sum_does_not_depend_on_a_stale_snapshot(): void
    {
        $this->leaveTheTestTransaction();
        $created = $this->committedChargeWithRival($charge, $rival);

        try {
            $paid = DB::transaction(function () use ($charge, $rival): array {
                // Fija la instantánea de la transacción antes de que el rival confirme.
                DB::table('charges')->where('id', $charge->id)->first();
                $this->commitRivalPayment($rival, $charge, '100.00');

                return (new ReflectionMethod(PaymentRegistrar::class, 'paidByCharge'))
                    ->invoke(app(PaymentRegistrar::class), [$charge->id]);
            });

            $this->assertSame([$charge->id => '100.00'], $paid);
        } finally {
            $this->cleanUp($created);
        }
    }

    public function test_the_voiding_check_does_not_depend_on_a_stale_snapshot(): void
    {
        $this->leaveTheTestTransaction();
        $created = $this->committedChargeWithRival($charge, $rival);

        try {
            $hasPayments = DB::transaction(function () use ($charge, $rival): bool {
                DB::table('charges')->where('id', $charge->id)->first();
                $this->commitRivalPayment($rival, $charge, '100.00');

                return Charge::query()->findOrFail($charge->id)->hasActivePaymentsLocked();
            });

            $this->assertTrue($hasPayments);
        } finally {
            $this->cleanUp($created);
        }
    }

    public function test_a_total_above_the_maximum_is_a_validation_error_not_a_server_error(): void
    {
        $student = Student::factory()->create();
        $a = $this->charge($student, '60000000.00');
        $b = $this->charge($student, '60000000.00');

        $errors = $this->lineError(fn () => $this->register($student, [$a->id => '60000000.00', $b->id => '60000000.00']));

        $this->assertSame(['El total del recibo supera el máximo permitido.'], $errors['lines']);
        $this->assertSame(0, Receipt::count());
        $this->assertSame(0, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_the_maximum_total_itself_is_accepted(): void
    {
        $student = Student::factory()->create();
        $a = $this->charge($student, '99999999.99');

        $receipt = $this->register($student, [$a->id => '99999999.99']);

        $this->assertSame('99999999.99', $receipt->total);
    }

    public function test_a_missing_counter_row_is_a_controlled_validation_error(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');
        DB::table('receipt_counters')->delete();

        $errors = $this->lineError(fn () => $this->register($student, [$charge->id => '100.00']));

        $this->assertSame(['No se pudo obtener el número de recibo. Contacte al administrador.'], $errors['lines']);
        $this->assertSame(0, Receipt::count());
    }

    public function test_a_validation_error_is_not_retried_by_the_transaction(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');
        $begun = 0;
        Event::listen(TransactionBeginning::class, function () use (&$begun): void {
            $begun++;
        });

        $this->lineError(fn () => $this->register($student, [$charge->id => '999.00']));

        $this->assertSame(1, $begun);
        $this->assertSame(0, Receipt::count());
    }

    public function test_voiding_twice_is_a_validation_error_that_is_not_retried(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('Administrador');
        $receipt = Receipt::factory()->voided()->create();
        $charge = Charge::factory()->other()->voided()->create();
        $begun = 0;
        Event::listen(TransactionBeginning::class, function () use (&$begun): void {
            $begun++;
        });

        $this->actingAs($admin)->patch(route('receipts.void', $receipt), ['void_reason' => 'Otra vez'])
            ->assertRedirect(route('receipts.show', $receipt))->assertSessionHasErrors('receipt');
        $this->assertSame(1, $begun);

        $this->actingAs($admin)->patch(route('charges.void', $charge), ['void_reason' => 'Otra vez'])
            ->assertRedirect(route('students.account', $charge->student_id))->assertSessionHasErrors('charge');
        $this->assertSame(2, $begun);
    }

    /**
     * Sale de la transacción que envuelve cada prueba para poder confirmar
     * datos desde dos conexiones reales.
     */
    private function leaveTheTestTransaction(): void
    {
        DB::select('select 1');

        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        config(['database.connections.mysql_rival' => config('database.connections.mysql')]);
    }

    /**
     * @return array{counter: int, charge: int, concept: int, student: int, users: list<int>}
     */
    private function committedChargeWithRival(?Charge &$charge, ?Connection &$rival): array
    {
        $counter = (int) DB::table('receipt_counters')->value('last_number');
        $charge = Charge::factory()->other()->create(['amount' => '500.00']);
        $rival = DB::connection('mysql_rival');

        return [
            'counter' => $counter,
            'charge' => $charge->id,
            'concept' => $charge->charge_concept_id,
            'student' => $charge->student_id,
            'users' => [$charge->created_by],
        ];
    }

    private function commitRivalPayment(Connection $rival, Charge $charge, string $amount): void
    {
        $rival->transaction(function () use ($rival, $charge, $amount): void {
            $userId = $charge->created_by;
            $number = (int) $rival->table('receipts')->max('number') + 1000;
            $receiptId = $rival->table('receipts')->insertGetId([
                'number' => $number, 'student_id' => $charge->student_id, 'student_name' => 'Rival', 'student_dni' => null,
                'issued_at' => now(), 'total' => $amount, 'payment_method' => 'Efectivo', 'payment_reference' => null,
                'received_by' => $userId, 'received_by_name' => 'Rival', 'status' => 'Emitido',
                'submission_token' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $rival->table('payments')->insert([
                'receipt_id' => $receiptId, 'charge_id' => $charge->id, 'description' => 'Rival', 'amount' => $amount,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /**
     * @param  array{counter: int, charge: int, concept: int, student: int, users: list<int>}  $created
     */
    private function cleanUp(array $created): void
    {
        $receiptIds = DB::table('payments')->where('charge_id', $created['charge'])->pluck('receipt_id');
        DB::table('payments')->where('charge_id', $created['charge'])->delete();
        DB::table('receipts')->whereIn('id', $receiptIds)->delete();
        DB::table('charges')->where('id', $created['charge'])->delete();
        DB::table('charge_concepts')->where('id', $created['concept'])->delete();
        DB::table('students')->where('id', $created['student'])->delete();
        DB::table('users')->whereIn('id', $created['users'])->delete();
        DB::table('receipt_counters')->where('id', 1)->update(['last_number' => $created['counter']]);
    }
}
