<?php

namespace Tests\Feature;

use App\Enums\ReceiptStatus;
use App\Enums\SubsedeContributionConcept;
use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Subsede;
use App\Models\SubsedeContribution;
use App\Models\User;
use App\Services\SubsedeContributionRegistrar;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class SubsedeContributionRegistrarTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @param  list<int>  $months
     */
    private function register(?Subsede $subsede = null, ?AcademicYear $year = null, SubsedeContributionConcept $concept = SubsedeContributionConcept::Enrollment, array $months = [], string $token = '', ?User $receiver = null, string $amount = '1500.00'): SubsedeContribution
    {
        return app(SubsedeContributionRegistrar::class)->register(
            $subsede ?? Subsede::factory()->create(),
            $year ?? AcademicYear::factory()->create(),
            $concept,
            $months,
            12,
            $amount,
            'Tesorero de la subsede',
            'Entrega en efectivo',
            $token === '' ? (string) Str::uuid() : $token,
            $receiver ?? User::factory()->create(['name' => 'Cajera Principal']),
        );
    }

    public function test_it_registers_a_contribution_with_copies_and_the_next_number(): void
    {
        $subsede = Subsede::factory()->create(['name' => 'El Triunfo']);
        $receiver = User::factory()->create(['name' => 'Cajera Principal']);

        $contribution = $this->register($subsede, null, SubsedeContributionConcept::Books, [], '', $receiver);

        $this->assertTrue($contribution->wasRecentlyCreated);
        $this->assertSame(1, $contribution->number);
        $this->assertSame('SUB-000001', $contribution->formatted_number);
        $this->assertSame('El Triunfo', $contribution->subsede_name);
        $this->assertSame('Cajera Principal', $contribution->received_by_name);
        $this->assertSame($receiver->id, $contribution->received_by);
        $this->assertSame(ReceiptStatus::Issued, $contribution->fresh()->status);
        $this->assertSame('1500.00', $contribution->fresh()->amount);
        $this->assertNull($contribution->fresh()->months);
        $this->assertEqualsWithDelta(now()->timestamp, $contribution->received_at->timestamp, 5);
    }

    public function test_numbers_are_consecutive_and_do_not_touch_the_receipt_counter(): void
    {
        $receiptCounter = DB::table('receipt_counters')->value('last_number');

        $first = $this->register();
        $second = $this->register();

        $this->assertSame([1, 2], [$first->number, $second->number]);
        $this->assertSame('SUB-000002', $second->formatted_number);
        $this->assertSame(2, (int) DB::table('subsede_contribution_counters')->where('id', 1)->value('last_number'));
        $this->assertSame($receiptCounter, DB::table('receipt_counters')->value('last_number'));
    }

    public function test_the_same_submission_token_returns_the_existing_contribution(): void
    {
        $subsede = Subsede::factory()->create();
        $token = (string) Str::uuid();

        $first = $this->register($subsede, null, SubsedeContributionConcept::Enrollment, [], $token);
        $again = $this->register($subsede, null, SubsedeContributionConcept::Enrollment, [], $token);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($again->wasRecentlyCreated);
        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, SubsedeContribution::count());
        $this->assertSame(1, (int) DB::table('subsede_contribution_counters')->value('last_number'));
    }

    public function test_the_same_token_for_another_subsede_is_rejected(): void
    {
        $token = (string) Str::uuid();
        $this->register(null, null, SubsedeContributionConcept::Enrollment, [], $token);

        $this->expectException(ValidationException::class);
        $this->register(Subsede::factory()->create(), null, SubsedeContributionConcept::Enrollment, [], $token);
    }

    public function test_months_are_normalized_sorted_and_without_repeats(): void
    {
        $contribution = $this->register(null, null, SubsedeContributionConcept::MonthlyContribution, [5, 2, 5, 11, 2]);

        $this->assertSame('2,5,11', $contribution->fresh()->months);
        $this->assertSame([2, 5, 11], $contribution->fresh()->month_numbers);
        $this->assertSame(['febrero', 'mayo', 'noviembre'], $contribution->fresh()->month_names);
    }

    public function test_months_are_required_only_for_the_monthly_contribution(): void
    {
        foreach ([
            [SubsedeContributionConcept::MonthlyContribution, []],
            [SubsedeContributionConcept::Enrollment, [3]],
            [SubsedeContributionConcept::MonthlyContribution, [1]],
            [SubsedeContributionConcept::MonthlyContribution, [12]],
        ] as [$concept, $months]) {
            try {
                $this->register(null, null, $concept, $months);
                $this->fail('Se esperaba un error de validación.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('months', $exception->errors());
            }
        }

        $this->assertSame(0, SubsedeContribution::count());
        $this->assertSame(0, (int) DB::table('subsede_contribution_counters')->value('last_number'));
    }

    public function test_an_inactive_subsede_is_rejected_and_consumes_no_number(): void
    {
        try {
            $this->register(Subsede::factory()->inactive()->create());
            $this->fail('Se esperaba un error de validación.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('subsede_id', $exception->errors());
        }

        $this->assertSame(0, (int) DB::table('subsede_contribution_counters')->value('last_number'));
    }

    public function test_amount_must_be_positive_and_within_the_limit(): void
    {
        foreach (['0.00', '100000000.00'] as $amount) {
            try {
                $this->register(amount: $amount);
                $this->fail('Se esperaba un error de validación.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('amount', $exception->errors());
            }
        }

        $this->assertSame('99999999.99', $this->register(amount: '99999999.99')->fresh()->amount);
    }

    public function test_the_counter_row_is_locked_inside_the_transaction(): void
    {
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->register();

        $locks = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, '`subsede_contribution_counters`') && str_starts_with(strtolower($sql), 'select')));

        $this->assertCount(1, $locks);
        $this->assertMatchesRegularExpression('/ for update$/', trim($locks[0]));
    }

    public function test_a_failed_registration_does_not_consume_a_number(): void
    {
        $this->register();

        try {
            $this->register(Subsede::factory()->inactive()->create());
        } catch (ValidationException) {
            // Esperado.
        }

        $this->assertSame(2, $this->register()->number);
    }

    public function test_a_contribution_cannot_be_deleted(): void
    {
        $contribution = SubsedeContribution::factory()->create();

        $this->expectException(LogicException::class);

        try {
            $contribution->delete();
        } finally {
            $this->assertSame(1, SubsedeContribution::count());
        }
    }

    public function test_a_contribution_can_only_change_by_being_voided_once(): void
    {
        $contribution = SubsedeContribution::factory()->create();

        foreach (['amount' => '1.00', 'students_count' => 3, 'subsede_name' => 'Otra', 'delivered_by' => 'Otro', 'notes' => 'x', 'months' => '2', 'number' => 99] as $attribute => $value) {
            $copy = SubsedeContribution::findOrFail($contribution->id);
            $copy->forceFill([$attribute => $value]);

            try {
                $copy->save();
                $this->fail("Se pudo modificar {$attribute}.");
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }

        $voider = User::factory()->create();
        $contribution->forceFill([
            'status' => ReceiptStatus::Voided, 'voided_at' => now(), 'voided_by' => $voider->id, 'voided_by_name' => $voider->name, 'void_reason' => 'Error',
        ])->save();

        $this->assertTrue(SubsedeContribution::findOrFail($contribution->id)->isVoided());

        $this->expectException(LogicException::class);
        $again = SubsedeContribution::findOrFail($contribution->id);
        $again->forceFill(['void_reason' => 'Otro motivo'])->save();
    }

    public function test_voiding_data_must_be_complete_in_the_database(): void
    {
        $contribution = SubsedeContribution::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('subsede_contributions')->where('id', $contribution->id)->update(['status' => 'Anulado']);
    }

    public function test_database_rejects_invalid_months_and_amounts(): void
    {
        $base = SubsedeContribution::factory()->make()->getAttributes();
        $base['received_at'] = now();
        $base['submission_token'] = (string) Str::uuid();

        $invalid = [
            ['amount' => '0.00'],
            ['students_count' => 0],
            ['concept' => 'Otro'],
            ['months' => '2,3'],
            ['concept' => 'Aporte de mensualidad', 'months' => null],
            ['concept' => 'Aporte de mensualidad', 'months' => '1,2'],
            ['concept' => 'Aporte de mensualidad', 'months' => 'dos'],
        ];

        foreach ($invalid as $index => $override) {
            $row = array_merge($base, $override, ['number' => 900 + $index, 'submission_token' => (string) Str::uuid()]);

            try {
                DB::table('subsede_contributions')->insert($row);
                $this->fail('La base aceptó '.json_encode($override));
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_it_changes_nothing_of_students_charges_payments_or_receipts(): void
    {
        $this->register();
        $this->register(null, null, SubsedeContributionConcept::MonthlyContribution, [2]);

        $this->assertSame(0, Charge::count() + Payment::count() + Receipt::count());
        $this->assertSame(0, (int) DB::table('receipt_counters')->value('last_number'));
    }
}
