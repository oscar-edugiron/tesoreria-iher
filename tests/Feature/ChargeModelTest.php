<?php

namespace Tests\Feature;

use App\Enums\ChargeConceptKind;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class ChargeModelTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_factory_states_and_helpers(): void
    {
        $monthly = Charge::factory()->monthly(3)->create();
        $other = Charge::factory()->other()->create();
        $voided = Charge::factory()->voided()->create();

        $this->assertSame(3, (int) $monthly->month);
        $this->assertNotNull($monthly->enrollment_id);
        $this->assertSame(ChargeConceptKind::Monthly, $monthly->chargeConcept->kind);
        $this->assertNull($other->enrollment_id);
        $this->assertNull($other->month);
        $this->assertFalse($other->isVoided());
        $this->assertTrue($voided->isVoided());
        $this->assertInstanceOf(User::class, $voided->voider);
        $this->assertInstanceOf(User::class, $voided->creator);
        $this->assertInstanceOf(Student::class, $monthly->student);
        $this->assertSame([$monthly->id, $other->id], Charge::notVoided()->orderBy('id')->pluck('id')->all());
        $this->assertFalse($monthly->hasActivePayments());
    }

    public function test_amount_is_an_exact_decimal_string_and_formatted(): void
    {
        $charge = Charge::factory()->other()->create(['amount' => '1250']);

        $this->assertSame('1250.00', $charge->fresh()->amount);
        $this->assertSame('L 1,250.00', $charge->fresh()->formatted_amount);
    }

    public function test_student_and_enrollment_have_charges_relations(): void
    {
        $charge = Charge::factory()->monthly(2)->create();

        $this->assertTrue($charge->student->charges->contains($charge));
        $this->assertTrue($charge->enrollment->charges->contains($charge));
    }

    public function test_mass_assignment_ignores_void_fields(): void
    {
        $charge = Charge::factory()->other()->create();
        $charge->fill(['voided_at' => now(), 'voided_by' => User::factory()->create()->id, 'void_reason' => 'x'])->save();

        $this->assertNull($charge->fresh()->voided_at);
        $this->assertNull($charge->fresh()->void_reason);
    }

    public function test_database_rejects_a_duplicate_enrollment_concept_and_month(): void
    {
        $s = $this->billingScenario();
        $user = User::factory()->create();
        $row = fn (array $extra = []) => $extra + [
            'student_id' => $s['student']->id,
            'enrollment_id' => $s['enrollment']->id,
            'charge_concept_id' => $s['concepts']['monthly']->id,
            'month' => 3,
            'description' => 'Mensualidad de marzo 2027',
            'amount' => '800.00',
            'created_by' => $user->id,
        ];

        Charge::forceCreate($row());
        $this->expectException(UniqueConstraintViolationException::class);
        Charge::forceCreate($row());
    }

    public function test_database_rejects_a_duplicate_with_null_month(): void
    {
        $s = $this->billingScenario();
        $user = User::factory()->create();
        $row = [
            'student_id' => $s['student']->id,
            'enrollment_id' => $s['enrollment']->id,
            'charge_concept_id' => $s['concepts']['books']->id,
            'month' => null,
            'description' => 'Libros 2027',
            'amount' => '1250.50',
            'created_by' => $user->id,
        ];

        Charge::forceCreate($row);
        $this->expectException(UniqueConstraintViolationException::class);
        Charge::forceCreate($row);
    }

    public function test_database_allows_repeated_other_charges_without_enrollment(): void
    {
        $concept = ChargeConcept::factory()->other()->create();
        Charge::factory()->count(2)->other()->create(['charge_concept_id' => $concept->id, 'student_id' => Student::factory()->create()->id]);

        $this->assertSame(2, Charge::count());
    }

    public function test_database_rejects_non_positive_amounts(): void
    {
        foreach (['0.00', '-5.00'] as $amount) {
            try {
                Charge::factory()->other()->create(['amount' => $amount]);
                $this->fail("Se aceptó el monto {$amount}.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('chk_charges_amount_positive', $e->getMessage());
            }
        }

        $this->assertSame(0, Charge::count());
    }

    public function test_database_rejects_a_month_outside_february_to_november(): void
    {
        foreach ([0, 1, 12, 13] as $month) {
            try {
                Charge::factory()->monthly(2)->create(['month' => $month]);
                $this->fail("Se aceptó el mes {$month}.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('chk_charges_month_range', $e->getMessage());
            }
        }

        $this->assertSame(0, Charge::count());
    }

    public function test_database_rejects_an_incoherent_voiding(): void
    {
        $user = User::factory()->create();

        foreach ([
            ['voided_at' => now(), 'voided_by' => null, 'void_reason' => null],
            ['voided_at' => null, 'voided_by' => $user->id, 'void_reason' => null],
            ['voided_at' => null, 'voided_by' => null, 'void_reason' => 'Motivo'],
            ['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => null],
        ] as $state) {
            try {
                Charge::factory()->other()->create($state);
                $this->fail('Se aceptó una anulación incoherente.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('chk_charges_void_state', $e->getMessage());
            }
        }

        $this->assertSame(0, Charge::count());
    }

    public function test_charged_student_enrollment_and_concept_cannot_be_deleted(): void
    {
        $charge = Charge::factory()->monthly(4)->create();

        foreach ([$charge->student, $charge->enrollment, $charge->chargeConcept, $charge->creator] as $model) {
            try {
                $model->delete();
                $this->fail('Se eliminó un registro con cargos.');
            } catch (QueryException) {
                $this->assertDatabaseHas('charges', ['id' => $charge->id]);
            }
        }

        $this->assertInstanceOf(Enrollment::class, $charge->enrollment->fresh());
    }
}
