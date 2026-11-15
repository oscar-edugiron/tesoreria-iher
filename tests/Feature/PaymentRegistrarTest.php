<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\PaymentRegistrar;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class PaymentRegistrarTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function registrar(): PaymentRegistrar
    {
        return app(PaymentRegistrar::class);
    }

    /**
     * @param  array<int, string>  $amounts
     */
    private function register(Student $student, array $amounts, ?string $token = null, ?User $user = null): Receipt
    {
        return $this->registrar()->register(
            $student,
            $amounts,
            PaymentMethod::Cash,
            null,
            $token ?? (string) Str::uuid(),
            $user ?? User::factory()->create(),
        );
    }

    private function charge(Student $student, string $amount = '500.00'): Charge
    {
        return Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => $amount]);
    }

    public function test_registers_a_receipt_with_its_lines_in_one_go(): void
    {
        Carbon::setTestNow('2026-11-15 10:00:00');
        $student = Student::factory()->create();
        $a = $this->charge($student, '100.10');
        $b = $this->charge($student, '200.20');
        $user = User::factory()->create();

        $receipt = $this->register($student, [$b->id => '200.20', $a->id => '100.10'], null, $user);

        $this->assertTrue($receipt->wasRecentlyCreated);
        $this->assertSame(1, $receipt->number);
        $this->assertSame('300.30', $receipt->total);
        $this->assertSame($user->id, $receipt->received_by);
        $this->assertSame(2, $receipt->payments()->count());
        $this->assertSame(1, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_a_failure_while_creating_a_payment_rolls_everything_back_without_consuming_a_number(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student);
        $this->register($student, [$charge->id => '100.00']);

        Payment::creating(function (): void {
            throw new RuntimeException('Fallo simulado');
        });

        try {
            $this->register($student, [$charge->id => '100.00']);
            $this->fail('Se esperaba la excepción simulada.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Fallo simulado', $exception->getMessage());
        }

        $this->assertSame(1, Receipt::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, (int) DB::table('receipt_counters')->value('last_number'));

        Payment::flushEventListeners();
        $next = $this->register($student, [$charge->id => '100.00']);
        $this->assertSame(2, $next->number);
    }

    public function test_numbering_is_correlative_without_gaps_even_after_failures(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student, '1000.00');

        $numbers = [];

        foreach (range(1, 3) as $i) {
            try {
                $this->register($student, [$charge->id => '999999.00']);
            } catch (ValidationException) {
                // Se rechaza sin consumir número.
            }

            $numbers[] = $this->register($student, [$charge->id => '10.00'])->number;
        }

        $this->assertSame([1, 2, 3], $numbers);
    }

    public function test_same_token_returns_the_existing_receipt(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student);
        $token = (string) Str::uuid();

        $first = $this->register($student, [$charge->id => '500.00'], $token);
        // Ya no queda pendiente: el segundo envío no debe validarse de nuevo.
        $second = $this->register($student, [$charge->id => '500.00'], $token);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Receipt::count());
        $this->assertSame(1, Payment::count());
    }

    public function test_same_token_for_another_student_is_rejected(): void
    {
        $student = Student::factory()->create();
        $other = Student::factory()->create();
        $token = (string) Str::uuid();
        $this->register($student, [$this->charge($student)->id => '10.00'], $token);

        try {
            $this->register($other, [$this->charge($other)->id => '10.00'], $token);
            $this->fail('Se esperaba un error de validación.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('submission_token', $exception->errors());
        }

        $this->assertSame(1, Receipt::count());
    }

    public function test_a_simultaneous_token_collision_returns_the_receipt_created_by_the_other_request(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student);
        $token = (string) Str::uuid();
        $inserted = false;

        // El otro envío inserta su recibo justo antes que el nuestro...
        Receipt::creating(function (Receipt $receipt) use (&$inserted, $student, $token): void {
            if ($inserted || $receipt->submission_token !== $token) {
                return;
            }

            $inserted = true;
            DB::table('receipts')->insert($this->rivalRow($student, $token));
        });
        // ...y, como en una base real, su recibo sobrevive a nuestra reversión.
        $reinserted = false;
        Event::listen(TransactionRolledBack::class, function () use (&$reinserted, &$inserted, $student, $token): void {
            if ($inserted && ! $reinserted) {
                $reinserted = true;
                DB::table('receipts')->insert($this->rivalRow($student, $token));
            }
        });

        $receipt = $this->register($student, [$charge->id => '500.00'], $token);

        $this->assertTrue($inserted);
        $this->assertFalse($receipt->wasRecentlyCreated);
        $this->assertSame($token, $receipt->submission_token);
        $this->assertSame(1, Receipt::count());
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, (int) DB::table('receipt_counters')->value('last_number'));
    }

    /**
     * @return array<string, mixed>
     */
    private function rivalRow(Student $student, string $token): array
    {
        return [
            'number' => 900, 'student_id' => $student->id, 'student_name' => 'Rival', 'student_dni' => null,
            'issued_at' => now(), 'total' => '500.00', 'payment_method' => 'Efectivo', 'payment_reference' => null,
            'received_by' => User::factory()->create()->id, 'received_by_name' => 'Rival', 'status' => 'Emitido', 'submission_token' => $token,
            'created_at' => now(), 'updated_at' => now(),
        ];
    }

    public function test_pending_is_recalculated_after_locking_so_a_concurrent_payment_is_never_exceeded(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');
        $fired = false;
        $reinserted = false;
        $makeRival = fn (): Receipt => Receipt::factory()->paying([[Charge::findOrFail($charge->id), '500.00']])->create();

        // Justo después de bloquear el cargo, "otra caja" cobra todo lo pendiente...
        DB::listen(function (QueryExecuted $query) use (&$fired, $makeRival): void {
            if ($fired || ! str_contains($query->sql, 'for update') || ! str_contains($query->sql, 'from `charges`')) {
                return;
            }

            $fired = true;
            $makeRival();
        });
        // ...y, como en una base real, su recibo sobrevive a nuestra reversión.
        Event::listen(TransactionRolledBack::class, function () use (&$fired, &$reinserted, $makeRival): void {
            if ($fired && ! $reinserted) {
                $reinserted = true;
                $makeRival();
            }
        });

        try {
            $this->register($student, [$charge->id => '500.00']);
            $this->fail('Se esperaba un error de validación.');
        } catch (ValidationException $exception) {
            $this->assertSame(['El monto no puede superar lo pendiente (L 0.00).'], $exception->errors()["lines.{$charge->id}.amount"]);
        }

        $this->assertTrue($fired);
        $this->assertSame(1, Receipt::count());
        $this->assertSame('500.00', $charge->fresh()->paidTotal());
    }

    public function test_a_charge_voided_in_the_meantime_is_rejected(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student);
        $fired = false;

        // Entre la validación del formulario y el cobro, el cargo se anula.
        Event::listen(TransactionBeginning::class, function () use (&$fired, $charge): void {
            if ($fired) {
                return;
            }

            $fired = true;
            DB::table('charges')->where('id', $charge->id)->update(['voided_at' => now(), 'voided_by' => User::factory()->create()->id, 'void_reason' => 'x']);
        });

        try {
            $this->register($student, [$charge->id => '10.00']);
            $this->fail('Se esperaba un error de validación.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines', $exception->errors());
        }

        $this->assertSame(0, Receipt::count());
        $this->assertSame(0, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_charges_are_locked_in_id_order(): void
    {
        $student = Student::factory()->create();
        $a = $this->charge($student);
        $b = $this->charge($student);
        $queries = [];

        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (str_contains($query->sql, 'for update')) {
                $queries[] = $query->sql;
            }
        });

        $this->register($student, [$b->id => '10.00', $a->id => '10.00']);

        $this->assertStringContainsString('from `charges`', $queries[0]);
        $this->assertStringContainsString('order by `id` asc', $queries[0]);
        $this->assertStringContainsString('`payments`', $queries[1]);
        $this->assertStringContainsString('receipt_counters', $queries[2]);
    }

    public function test_voided_receipt_payments_do_not_count_as_paid(): void
    {
        $student = Student::factory()->create();
        $charge = $this->charge($student, '500.00');
        Receipt::factory()->voided()->paying([[$charge, '500.00']])->create();

        $receipt = $this->register($student, [$charge->id => '500.00']);

        $this->assertSame('500.00', $receipt->total);
        $this->assertSame('0.00', $charge->fresh()->pendingTotal());
    }
}
