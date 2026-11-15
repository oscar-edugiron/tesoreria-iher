<?php

namespace Tests\Feature;

use App\Models\Career;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Fee;
use App\Services\EnrollmentChargeGenerator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class EnrollmentChargeGeneratorTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private function generator(): EnrollmentChargeGenerator
    {
        return new EnrollmentChargeGenerator;
    }

    public function test_plan_lists_twelve_charges_with_exact_descriptions_and_total(): void
    {
        $s = $this->billingScenario();

        $plan = $this->generator()->plan($s['enrollment']);

        $this->assertSame([], $plan->errors);
        $this->assertCount(12, $plan->items);
        $this->assertSame(
            ['Matrícula 2027', 'Libros 2027', 'Mensualidad de febrero 2027', 'Mensualidad de marzo 2027', 'Mensualidad de abril 2027', 'Mensualidad de mayo 2027', 'Mensualidad de junio 2027', 'Mensualidad de julio 2027', 'Mensualidad de agosto 2027', 'Mensualidad de septiembre 2027', 'Mensualidad de octubre 2027', 'Mensualidad de noviembre 2027'],
            array_map(fn ($item) => $item->description, $plan->items),
        );
        $this->assertSame('9750.50', $plan->pendingTotal());
        $this->assertSame('L 9,750.50', $plan->formattedPendingTotal());
        $this->assertTrue($plan->canGenerate());
        $this->assertSame(0, Charge::count());
    }

    public function test_generate_creates_everything_with_the_creator(): void
    {
        $s = $this->billingScenario();
        $user = $this->administrator();

        $plan = $this->generator()->generate($s['enrollment'], $user);

        $this->assertSame(12, $plan->created);
        $this->assertSame(12, Charge::count());
        $this->assertSame(12, Charge::where('created_by', $user->id)->where('student_id', $s['student']->id)->where('enrollment_id', $s['enrollment']->id)->count());
        $this->assertSame([2, 3, 4, 5, 6, 7, 8, 9, 10, 11], Charge::whereNotNull('month')->orderBy('month')->pluck('month')->map(fn ($m) => (int) $m)->all());
    }

    public function test_second_generation_creates_nothing_and_reports_up_to_date(): void
    {
        $s = $this->billingScenario();
        $user = $this->administrator();
        $this->generator()->generate($s['enrollment'], $user);

        $plan = $this->generator()->generate($s['enrollment'], $user);

        $this->assertSame(0, $plan->created);
        $this->assertTrue($plan->isUpToDate());
        $this->assertFalse($plan->canGenerate());
        $this->assertSame(12, Charge::count());
    }

    public function test_missing_fee_blocks_everything_and_names_it(): void
    {
        $s = $this->billingScenario();
        $s['fees']['books']->delete();

        $plan = $this->generator()->generate($s['enrollment'], $this->administrator());

        $this->assertSame(['Falta la tarifa de Libros para 2027, Primero, Sin carrera.'], $plan->errors);
        $this->assertSame(0, $plan->created);
        $this->assertSame(0, Charge::count());
        $this->assertFalse($plan->canGenerate());
    }

    public function test_missing_fee_message_names_the_career(): void
    {
        $career = Career::factory()->create(['name' => 'Bachillerato']);
        $s = $this->billingScenario($career);
        $s['fees']['monthly']->delete();

        $plan = $this->generator()->plan($s['enrollment']);

        $this->assertSame(['Falta la tarifa de Mensualidad para 2027, Primero, Bachillerato.'], $plan->errors);
    }

    public function test_inactive_fee_counts_as_missing(): void
    {
        $s = $this->billingScenario();
        $s['fees']['enrollment']->update(['is_active' => false]);

        $plan = $this->generator()->plan($s['enrollment']);

        $this->assertSame(['Falta la tarifa de Matrícula para 2027, Primero, Sin carrera.'], $plan->errors);
    }

    public function test_fee_of_another_career_year_or_grade_is_not_used(): void
    {
        $career = Career::factory()->create();
        $s = $this->billingScenario();
        Fee::query()->update(['career_id' => $career->id]);

        $plan = $this->generator()->plan($s['enrollment']);

        $this->assertCount(3, $plan->errors);
        $this->assertSame(0, count($plan->items));
    }

    public function test_career_enrollment_uses_only_fees_of_that_career(): void
    {
        $career = Career::factory()->create(['name' => 'Bachillerato']);
        $s = $this->billingScenario($career);
        Fee::factory()->create([
            'academic_year_id' => $s['year']->id,
            'grade_id' => $s['grade']->id,
            'career_id' => null,
            'charge_concept_id' => $s['concepts']['books']->id,
            'amount' => '1.00',
        ]);

        $this->generator()->generate($s['enrollment'], $this->administrator());

        $this->assertSame('1250.50', Charge::where('charge_concept_id', $s['concepts']['books']->id)->firstOrFail()->amount);
    }

    public function test_missing_or_inactive_books_concept_is_not_required_nor_generated(): void
    {
        $s = $this->billingScenario();
        $s['concepts']['books']->update(['is_active' => false]);

        $plan = $this->generator()->generate($s['enrollment'], $this->administrator());

        $this->assertSame(11, $plan->created);
        $this->assertSame(0, Charge::where('charge_concept_id', $s['concepts']['books']->id)->count());
    }

    public function test_nonexistent_books_concept_is_not_required(): void
    {
        $s = $this->billingScenario();
        $s['fees']['books']->delete();
        $s['concepts']['books']->delete();

        $plan = $this->generator()->generate($s['enrollment'], $this->administrator());

        $this->assertSame([], $plan->errors);
        $this->assertSame(11, $plan->created);
    }

    public function test_no_generable_concepts_generates_nothing(): void
    {
        $s = $this->billingScenario();
        ChargeConcept::query()->update(['is_active' => false]);

        $plan = $this->generator()->generate($s['enrollment'], $this->administrator());

        $this->assertSame(['No hay conceptos de cobro activos de matrícula, mensualidad o libros para generar cargos.'], $plan->errors);
        $this->assertSame(0, Charge::count());
    }

    public function test_withdrawn_enrollment_is_rejected(): void
    {
        $s = $this->billingScenario();
        $s['enrollment']->update(['status' => 'Retirado', 'withdrawn_on' => now()->toDateString()]);

        $plan = $this->generator()->generate($s['enrollment']->fresh(), $this->administrator());

        $this->assertSame(['No se pueden generar cargos para una matrícula retirada.'], $plan->errors);
        $this->assertSame(0, Charge::count());
    }

    public function test_only_new_charges_are_created_when_a_concept_becomes_generable_later(): void
    {
        $s = $this->billingScenario();
        $s['concepts']['books']->update(['is_active' => false]);
        $user = $this->administrator();
        $this->generator()->generate($s['enrollment'], $user);
        $s['concepts']['books']->update(['is_active' => true]);

        $plan = $this->generator()->generate($s['enrollment'], $user);

        $this->assertSame(1, $plan->created);
        $this->assertSame(12, Charge::count());
        $this->assertSame('Libros 2027', Charge::latest('id')->firstOrFail()->description);
    }

    public function test_changing_a_fee_later_does_not_alter_existing_charges(): void
    {
        $s = $this->billingScenario();
        $user = $this->administrator();
        $this->generator()->generate($s['enrollment'], $user);
        $s['fees']['monthly']->update(['amount' => '999.00']);

        $plan = $this->generator()->generate($s['enrollment'], $user);

        $this->assertSame(0, $plan->created);
        $this->assertSame(10, Charge::where('amount', '800.00')->count());
        $this->assertSame(0, Charge::where('amount', '999.00')->count());
    }

    public function test_voided_charge_is_not_regenerated(): void
    {
        $s = $this->billingScenario();
        $user = $this->administrator();
        $this->generator()->generate($s['enrollment'], $user);
        Charge::where('description', 'Libros 2027')->firstOrFail()->forceFill([
            'voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => 'Error',
        ])->save();

        $plan = $this->generator()->generate($s['enrollment'], $user);

        $this->assertSame(0, $plan->created);
        $this->assertSame(12, Charge::count());
    }

    public function test_existing_charges_are_marked_in_the_plan(): void
    {
        $s = $this->billingScenario();
        $this->generator()->generate($s['enrollment'], $this->administrator());
        Charge::where('description', 'Libros 2027')->delete();

        $plan = $this->generator()->plan($s['enrollment']);

        $this->assertCount(1, $plan->pending());
        $this->assertSame('Libros 2027', $plan->pending()[0]->description);
        $this->assertSame('1250.50', $plan->pendingTotal());
        $this->assertTrue($plan->items[0]->exists);
    }
}
