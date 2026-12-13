<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Fee;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class ChargeGenerationTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    /**
     * @return list<array{string, string}>
     */
    private function routes(int $enrollmentId): array
    {
        return [
            ['get', "/enrollments/{$enrollmentId}/charges/generate"],
            ['post', "/enrollments/{$enrollmentId}/charges/generate"],
        ];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $s = $this->billingScenario();

        foreach ($this->routes($s['enrollment']->id) as [$method, $uri]) {
            $this->{$method}($uri)->assertRedirect('/login');
        }

        $this->assertSame(0, Charge::count());
    }

    public function test_users_without_permission_get_forbidden(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $s = $this->billingScenario();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            foreach ($this->routes($s['enrollment']->id) as [$method, $uri]) {
                $this->actingAs($user)->{$method}($uri)->assertForbidden();
            }
        }

        $this->assertSame(0, Charge::count());
    }

    public function test_user_with_only_view_permission_cannot_generate(): void
    {
        $user = $this->userWith(['charges.view']);
        $s = $this->billingScenario();

        foreach ($this->routes($s['enrollment']->id) as [$method, $uri]) {
            $this->actingAs($user)->{$method}($uri)->assertForbidden();
        }

        $this->assertSame(0, Charge::count());
    }

    public function test_inactive_account_cannot_generate(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']))->assertRedirect('/login');
        $this->assertGuest();
        $this->actingAs($admin)->get(route('enrollments.charges.preview', $s['enrollment']))->assertRedirect('/login');
        $this->assertSame(0, Charge::count());
    }

    public function test_nonexistent_enrollment_gives_404(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/enrollments/999/charges/generate')->assertNotFound();
        $this->actingAs($admin)->post('/enrollments/999/charges/generate')->assertNotFound();
    }

    public function test_preview_shows_the_charges_that_would_be_created(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();

        $this->actingAs($admin)->get(route('enrollments.charges.preview', $s['enrollment']))->assertOk()
            ->assertSee('Generar cargos | Tesorería IHER')
            ->assertSee($s['student']->first_names)
            ->assertSee('2027')
            ->assertSee('Primero')
            ->assertSee('Sin carrera')
            ->assertSee('Matrícula 2027')
            ->assertSee('Libros 2027')
            ->assertSee('Mensualidad de febrero 2027')
            ->assertSee('Mensualidad de noviembre 2027')
            ->assertSee('L 500.00')
            ->assertSee('L 1,250.50')
            ->assertSee('L 800.00')
            ->assertSee('L 9,750.50')
            ->assertDontSee('Ya generado')
            ->assertSee('Generar cargos</button>', false)
            ->assertSee('Cancelar')
            ->assertSee(route('enrollments.charges.generate', $s['enrollment']), false);
    }

    public function test_preview_marks_existing_charges_and_totals_only_the_new_ones(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']));
        Charge::where('description', 'Libros 2027')->delete();

        $this->actingAs($admin)->get(route('enrollments.charges.preview', $s['enrollment']))->assertOk()
            ->assertSee('Ya generado')
            ->assertSee('L 1,250.50')
            ->assertSee('Generar cargos</button>', false);
        $this->assertSame(11, substr_count($this->actingAs($admin)->get(route('enrollments.charges.preview', $s['enrollment']))->getContent(), 'Ya generado'));
    }

    public function test_preview_reports_missing_fees_and_hides_the_button(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $s['fees']['books']->delete();

        $this->actingAs($admin)->get(route('enrollments.charges.preview', $s['enrollment']))->assertOk()
            ->assertSee('Falta la tarifa de Libros para 2027, Primero, Sin carrera.')
            ->assertDontSee('Generar cargos</button>', false);
    }

    public function test_preview_for_a_withdrawn_enrollment_has_no_button(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $s['enrollment']->update(['status' => 'Retirado', 'withdrawn_on' => now()->toDateString()]);

        $this->actingAs($admin)->get(route('enrollments.charges.preview', $s['enrollment']))->assertOk()
            ->assertSee('No se pueden generar cargos para una matrícula retirada.')
            ->assertDontSee('Generar cargos</button>', false);
    }

    public function test_preview_when_everything_exists_says_so(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']));

        $this->actingAs($admin)->get(route('enrollments.charges.preview', $s['enrollment']))->assertOk()
            ->assertSee('Los cargos de esta matrícula ya estaban generados.')
            ->assertDontSee('Generar cargos</button>', false);
    }

    public function test_generation_creates_the_twelve_charges_and_redirects_to_the_account(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();

        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']))
            ->assertRedirect(route('students.account', $s['student']))
            ->assertSessionHas('status', 'Se generaron 12 cargos.');

        $this->assertSame(12, Charge::count());
        $this->assertSame(1, Charge::where('description', 'Matrícula 2027')->where('amount', '500.00')->whereNull('month')->count());
        $this->assertSame(1, Charge::where('description', 'Libros 2027')->where('amount', '1250.50')->whereNull('month')->count());
        $this->assertSame(1, Charge::where('description', 'Mensualidad de marzo 2027')->where('amount', '800.00')->where('month', 3)->count());
        $this->assertSame(10, Charge::whereNotNull('month')->count());
        $this->assertSame(12, Charge::where('created_by', $admin->id)->where('student_id', $s['student']->id)->where('enrollment_id', $s['enrollment']->id)->whereNull('voided_at')->count());
    }

    public function test_generating_twice_does_not_duplicate_and_reports_it(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();

        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']));
        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']))
            ->assertRedirect(route('students.account', $s['student']))
            ->assertSessionHas('status', 'Los cargos de esta matrícula ya estaban generados.');

        $this->assertSame(12, Charge::count());
    }

    public function test_missing_fee_generates_nothing_and_reports_it(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $s['fees']['monthly']->update(['is_active' => false]);

        $this->actingAs($admin)->from(route('enrollments.charges.preview', $s['enrollment']))
            ->post(route('enrollments.charges.generate', $s['enrollment']))
            ->assertRedirect(route('enrollments.charges.preview', $s['enrollment']))
            ->assertSessionHasErrors('charges');

        $this->assertSame(0, Charge::count());
        $this->assertStringContainsString(
            'Falta la tarifa de Mensualidad para 2027, Primero, Sin carrera.',
            session('errors')->first('charges'),
        );
    }

    public function test_withdrawn_enrollment_is_rejected_on_post(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $s['enrollment']->update(['status' => 'Retirado', 'withdrawn_on' => now()->toDateString()]);

        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']))
            ->assertRedirect(route('enrollments.charges.preview', $s['enrollment']))
            ->assertSessionHasErrors(['charges' => 'No se pueden generar cargos para una matrícula retirada.']);

        $this->assertSame(0, Charge::count());
    }

    public function test_charges_already_created_keep_their_amount_when_the_fee_changes(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']));
        Fee::where('id', $s['fees']['monthly']->id)->update(['amount' => '1.00']);

        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']));

        $this->assertSame(10, Charge::where('amount', '800.00')->count());
    }

    public function test_a_concurrent_duplicate_is_reported_without_a_server_error_or_duplicates(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $done = false;

        Charge::creating(function (Charge $charge) use (&$done, $s, $admin): void {
            if ($done || $charge->description !== 'Libros 2027') {
                return;
            }

            $done = true;
            DB::table('charges')->insert([
                'student_id' => $s['student']->id,
                'enrollment_id' => $s['enrollment']->id,
                'charge_concept_id' => $s['concepts']['books']->id,
                'month' => null,
                'description' => 'Libros 2027',
                'amount' => '1250.50',
                'created_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']))
            ->assertRedirect(route('enrollments.charges.preview', $s['enrollment']))
            ->assertSessionHasErrors('charges');

        Charge::flushEventListeners();
        $this->assertSame(0, Charge::count());
    }

    public function test_extra_fields_in_the_request_are_ignored(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $other = User::factory()->create();

        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']), [
            'created_by' => $other->id, 'amount' => '1.00', 'student_id' => 999, 'voided_at' => now()->toDateTimeString(),
        ]);

        $this->assertSame(12, Charge::where('created_by', $admin->id)->whereNull('voided_at')->count());
        $this->assertSame(0, Charge::where('amount', '1.00')->count());
    }
}
