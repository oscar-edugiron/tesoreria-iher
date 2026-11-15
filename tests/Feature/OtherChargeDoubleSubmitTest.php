<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class OtherChargeDoubleSubmitTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(ChargeConcept $concept, string|array|null $token): array
    {
        return ['charge_concept_id' => $concept->id, 'description' => 'Uniforme', 'amount' => '150.00', 'submission_token' => $token];
    }

    public function test_the_form_carries_a_hidden_uuid_token_that_changes_on_every_load(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        ChargeConcept::factory()->other()->create();

        $tokens = [];

        foreach ([1, 2] as $ignored) {
            $html = $this->actingAs($admin)->get(route('students.charges.create', $student))->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<input type="hidden" name="submission_token" value="([0-9a-f-]{36})"/', $html, $matches));
            $this->assertTrue(Str::isUuid($matches[1]));
            $tokens[] = $matches[1];
        }

        $this->assertNotSame($tokens[0], $tokens[1]);
    }

    public function test_the_token_is_required_and_must_be_a_uuid(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();

        foreach ([null, '', 'no-es-uuid', ['x']] as $token) {
            $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, $token))
                ->assertSessionHasErrors('submission_token');
        }

        $this->assertSame(0, Charge::count());
    }

    public function test_sending_the_same_form_twice_creates_one_charge_and_says_so(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();
        $token = (string) Str::uuid();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, $token))
            ->assertRedirect(route('students.account', $student))
            ->assertSessionHas('status', 'Cobro registrado correctamente.');

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, strtoupper($token)))
            ->assertRedirect(route('students.account', $student))
            ->assertSessionHas('status', 'Este cobro ya estaba registrado.');

        $this->assertSame(1, Charge::count());
        $this->assertSame($token, Charge::firstOrFail()->submission_token);
    }

    public function test_a_token_that_belongs_to_another_student_is_a_generic_error(): void
    {
        $admin = $this->administrator();
        $owner = Student::factory()->create();
        $other = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();
        $token = (string) Str::uuid();

        $this->actingAs($admin)->post(route('students.charges.store', $owner), $this->payload($concept, $token));

        $this->actingAs($admin)->post(route('students.charges.store', $other), $this->payload($concept, $token))
            ->assertSessionHasErrors(['submission_token' => 'No se pudo registrar el cobro. Vuelva a cargar el formulario e intente de nuevo.']);

        $this->assertSame(1, Charge::count());
        $this->assertSame(0, $other->charges()->count());
    }

    public function test_the_database_rejects_a_duplicate_token(): void
    {
        $token = (string) Str::uuid();
        Charge::factory()->other()->create(['submission_token' => $token]);

        $this->expectException(QueryException::class);

        Charge::factory()->other()->create(['submission_token' => $token]);
    }

    public function test_a_simultaneous_collision_on_the_unique_index_is_not_a_server_error(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();
        $token = (string) Str::uuid();

        // Simula al envío rival que confirma justo después de la comprobación
        // previa: se inserta al crear, antes de que lo haga este envío.
        Charge::creating(function (Charge $charge) use ($student, $concept, $token): void {
            DB::table('charges')->insert([
                'student_id' => $student->id, 'charge_concept_id' => $concept->id, 'description' => 'Rival', 'amount' => '150.00',
                'created_by' => $charge->created_by, 'submission_token' => $token, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, $token))
            ->assertRedirect(route('students.account', $student))
            ->assertSessionHas('status', 'Este cobro ya estaba registrado.');

        $this->assertSame(1, Charge::count());
    }

    public function test_charges_generated_from_an_enrollment_have_no_token(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();

        $this->actingAs($admin)->post(route('enrollments.charges.generate', $scenario['enrollment']))->assertSessionHasNoErrors();

        $this->assertGreaterThan(0, Charge::count());
        $this->assertSame(0, Charge::whereNotNull('submission_token')->count());
    }
}
