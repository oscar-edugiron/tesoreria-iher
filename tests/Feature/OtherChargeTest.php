<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class OtherChargeTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(ChargeConcept $concept, string $amount = '150.00', string $description = 'Uniforme deportivo'): array
    {
        return ['charge_concept_id' => $concept->id, 'description' => $description, 'amount' => $amount, 'submission_token' => (string) Str::uuid()];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $student = Student::factory()->create();

        $this->get("/students/{$student->id}/charges/create")->assertRedirect('/login');
        $this->post("/students/{$student->id}/charges")->assertRedirect('/login');
    }

    public function test_users_without_permission_get_forbidden(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            $this->actingAs($user)->get(route('students.charges.create', $student))->assertForbidden();
            $this->actingAs($user)->post(route('students.charges.store', $student), $this->payload($concept))->assertForbidden();
        }

        $this->assertSame(0, Charge::count());
    }

    public function test_user_with_only_view_permission_is_forbidden(): void
    {
        $user = $this->userWith(['charges.view']);
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();

        $this->actingAs($user)->get(route('students.charges.create', $student))->assertForbidden();
        $this->actingAs($user)->post(route('students.charges.store', $student), $this->payload($concept))->assertForbidden();
        $this->assertSame(0, Charge::count());
    }

    public function test_inactive_account_cannot_register(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept))->assertRedirect('/login');
        $this->assertSame(0, Charge::count());
    }

    public function test_form_lists_only_active_other_concepts(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        ChargeConcept::factory()->other()->create(['name' => 'Uniforme']);
        ChargeConcept::factory()->other()->inactive()->create(['name' => 'Constancia vieja']);
        ChargeConcept::factory()->monthly()->create(['name' => 'Mensualidad']);
        ChargeConcept::factory()->books()->create(['name' => 'Libros']);
        ChargeConcept::factory()->enrollment()->create(['name' => 'Matrícula']);

        $this->actingAs($admin)->get(route('students.charges.create', $student))->assertOk()
            ->assertSee('Registrar otro cobro | Tesorería IHER')
            ->assertSee($student->first_names)
            ->assertSee('Uniforme')
            ->assertDontSee('Constancia vieja')
            ->assertDontSee('Mensualidad')
            ->assertDontSee('Libros')
            ->assertSee('name="description"', false)
            ->assertSee('name="amount"', false)
            ->assertSee(route('students.account', $student), false);
    }

    public function test_form_shows_a_notice_when_there_are_no_active_other_concepts(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        ChargeConcept::factory()->monthly()->create();

        $this->actingAs($admin)->get(route('students.charges.create', $student))->assertOk()
            ->assertSee('No hay conceptos de cobro activos de tipo Otro.')
            ->assertDontSee('<select', false);
    }

    public function test_administrator_registers_an_other_charge(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, '1250.5', '  Uniforme    de   gala  '))
            ->assertRedirect(route('students.account', $student))
            ->assertSessionHas('status', 'Cobro registrado correctamente.');

        $charge = Charge::firstOrFail();
        $this->assertSame($student->id, $charge->student_id);
        $this->assertNull($charge->enrollment_id);
        $this->assertNull($charge->month);
        $this->assertSame($concept->id, $charge->charge_concept_id);
        $this->assertSame('Uniforme de gala', $charge->description);
        $this->assertSame('1250.50', $charge->amount);
        $this->assertSame($admin->id, $charge->created_by);
        $this->assertNull($charge->voided_at);
    }

    public function test_two_identical_other_charges_are_allowed(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept))->assertRedirect();
        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept))->assertRedirect();

        $this->assertSame(2, Charge::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonOtherKinds(): array
    {
        return ['matrícula' => ['enrollment'], 'mensualidad' => ['monthly'], 'libros' => ['books']];
    }

    #[DataProvider('nonOtherKinds')]
    public function test_concepts_of_generated_kinds_are_rejected(string $state): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->{$state}()->create();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept))
            ->assertSessionHasErrors('charge_concept_id');
        $this->assertSame(0, Charge::count());
    }

    public function test_inactive_nonexistent_or_missing_concept_is_rejected(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $inactive = ChargeConcept::factory()->other()->inactive()->create();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($inactive))->assertSessionHasErrors('charge_concept_id');
        $this->actingAs($admin)->post(route('students.charges.store', $student), ['charge_concept_id' => 9999, 'description' => 'x', 'amount' => '1'])->assertSessionHasErrors('charge_concept_id');
        $this->actingAs($admin)->post(route('students.charges.store', $student), ['description' => 'x', 'amount' => '1'])->assertSessionHasErrors(['charge_concept_id' => 'Seleccione el concepto de cobro.']);
        $this->assertSame(0, Charge::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidAmounts(): array
    {
        return ['cero' => ['0'], 'cero decimal' => ['0.00'], 'negativo' => ['-5'], 'tres decimales' => ['10.123'], 'texto' => ['abc'], 'vacío' => [''], 'excede el máximo' => ['100000000.00'], 'notación' => ['1e2']];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_amounts_are_rejected(string $amount): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, $amount))
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, Charge::count());
    }

    public function test_boundary_amounts_are_accepted_exactly(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, '0.01'))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, '99999999.99'))->assertSessionHasNoErrors();

        $this->assertSame(['0.01', '99999999.99'], Charge::orderBy('id')->pluck('amount')->all());
    }

    public function test_description_is_required_and_limited(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, '10', ''))->assertSessionHasErrors(['description' => 'La descripción es obligatoria.']);
        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, '10', '    '))->assertSessionHasErrors('description');
        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, '10', str_repeat('a', 256)))->assertSessionHasErrors(['description' => 'La descripción no puede superar los 255 caracteres.']);
        $this->assertSame(0, Charge::count());

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept, '10', str_repeat('a', 255)))->assertSessionHasNoErrors();
        $this->assertSame(1, Charge::count());
    }

    public function test_written_values_are_kept_after_an_error(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $concept = ChargeConcept::factory()->other()->create(['name' => 'Uniforme']);

        $this->actingAs($admin)->from(route('students.charges.create', $student))
            ->post(route('students.charges.store', $student), $this->payload($concept, 'abc', 'Uniforme de gala'))
            ->assertRedirect(route('students.charges.create', $student));

        $this->actingAs($admin)->get(route('students.charges.create', $student))->assertOk()
            ->assertSee('value="Uniforme de gala"', false)
            ->assertSee('value="abc"', false)
            ->assertSee('El monto debe ser un número.')
            ->assertSee('value="'.$concept->id.'" selected', false);
    }

    public function test_extra_fields_are_ignored(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $anotherStudent = Student::factory()->create();
        $someone = User::factory()->create();
        $concept = ChargeConcept::factory()->other()->create();
        $enrollment = Enrollment::factory()->create();

        $this->actingAs($admin)->post(route('students.charges.store', $student), $this->payload($concept) + [
            'student_id' => $anotherStudent->id,
            'voided_at' => now()->toDateTimeString(),
            'voided_by' => $someone->id,
            'void_reason' => 'x',
            'created_by' => $someone->id,
            'enrollment_id' => $enrollment->id,
            'month' => 5,
        ])->assertRedirect(route('students.account', $student));

        $charge = Charge::firstOrFail();
        $this->assertSame($student->id, $charge->student_id);
        $this->assertSame($admin->id, $charge->created_by);
        $this->assertNull($charge->enrollment_id);
        $this->assertNull($charge->month);
        $this->assertNull($charge->voided_at);
        $this->assertNull($charge->voided_by);
        $this->assertNull($charge->void_reason);
    }

    public function test_nonexistent_student_gives_404(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/students/999/charges/create')->assertNotFound();
        $this->actingAs($admin)->post('/students/999/charges', [])->assertNotFound();
    }
}
