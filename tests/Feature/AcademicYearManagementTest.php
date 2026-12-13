<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AcademicYearManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    /**
     * @return list<array{string, string}>
     */
    private function protectedRoutes(int $id): array
    {
        return [
            ['get', '/academic-years'],
            ['get', '/academic-years/create'],
            ['post', '/academic-years'],
            ['get', "/academic-years/{$id}/edit"],
            ['put', "/academic-years/{$id}"],
            ['patch', "/academic-years/{$id}/deactivate"],
            ['patch', "/academic-years/{$id}/activate"],
        ];
    }

    public function test_guest_is_redirected_to_login_on_every_route(): void
    {
        foreach ($this->protectedRoutes(1) as [$method, $uri]) {
            $this->{$method}($uri)->assertRedirect('/login');
        }
    }

    public function test_users_without_permission_get_forbidden_on_every_route(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $year = AcademicYear::factory()->create();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            foreach ($this->protectedRoutes($year->id) as [$method, $uri]) {
                $this->actingAs($user)->{$method}($uri)->assertForbidden();
            }
        }

        $this->assertTrue($year->fresh()->is_active);
    }

    public function test_inactive_account_cannot_create_or_edit(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2026]);
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->post('/academic-years', ['year' => '2027'])->assertRedirect('/login');
        $this->assertGuest();
        $this->actingAs($admin)->put("/academic-years/{$year->id}", ['year' => '2028'])->assertRedirect('/login');
        $this->assertGuest();

        $this->assertSame(1, AcademicYear::count());
        $this->assertSame(2026, $year->fresh()->year);
    }

    public function test_nonexistent_id_gives_404(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/academic-years/999/edit')->assertNotFound();
        $this->actingAs($admin)->put('/academic-years/999', ['year' => '2027'])->assertNotFound();
        $this->actingAs($admin)->patch('/academic-years/999/deactivate')->assertNotFound();
        $this->actingAs($admin)->patch('/academic-years/999/activate')->assertNotFound();
    }

    public function test_index_shows_an_empty_message(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/academic-years')->assertOk()
            ->assertSee('Años académicos | Tesorería IHER')
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee('No hay años académicos registrados.')
            ->assertSee(route('academic-years.create'), false)
            ->assertSee(route('catalogs.home'), false);
    }

    public function test_index_lists_years_from_the_most_recent_to_the_oldest_including_inactive_ones(): void
    {
        $admin = $this->administrator();
        AcademicYear::factory()->create(['year' => 2025]);
        AcademicYear::factory()->inactive()->create(['year' => 2027]);
        AcademicYear::factory()->create(['year' => 2026]);

        $this->actingAs($admin)->get('/academic-years')->assertOk()
            ->assertSeeInOrder(['2027', 'Inactivo', '2026', 'Activo', '2025'])
            ->assertSee('Reactivar')
            ->assertSee('Desactivar');
    }

    public function test_create_form_and_store(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/academic-years/create')->assertOk()
            ->assertSee('Crear año académico | Tesorería IHER')
            ->assertSee('name="year"', false)
            ->assertSee('Cancelar');

        $this->actingAs($admin)->post('/academic-years', ['year' => '2027'])
            ->assertRedirect(route('academic-years.index'))
            ->assertSessionHas('status', 'Año académico creado correctamente.');

        $this->assertDatabaseHas('academic_years', ['year' => 2027, 'is_active' => true]);
    }

    public function test_edit_form_and_update(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2026]);

        $this->actingAs($admin)->get("/academic-years/{$year->id}/edit")->assertOk()
            ->assertSee('Editar año académico | Tesorería IHER')
            ->assertSee('value="2026"', false);

        $this->actingAs($admin)->put("/academic-years/{$year->id}", ['year' => '2028'])
            ->assertRedirect(route('academic-years.index'))
            ->assertSessionHas('status', 'Año académico actualizado correctamente.');

        $this->assertSame(2028, $year->fresh()->year);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidYears(): array
    {
        return [
            'vacío' => ['', 'El año es obligatorio.'],
            'texto' => ['abc', 'El año debe ser un número entero.'],
            'decimal' => ['2027.5', 'El año debe ser un número entero.'],
            'muy antiguo' => ['1999', 'El año no puede ser anterior a 2000.'],
            'muy lejano' => ['2101', 'El año no puede ser posterior a 2100.'],
        ];
    }

    #[DataProvider('invalidYears')]
    public function test_year_is_validated_on_store(mixed $value, string $message): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->from('/academic-years/create')->post('/academic-years', ['year' => $value])
            ->assertRedirect('/academic-years/create')
            ->assertSessionHasErrors(['year' => $message]);

        $this->assertSame(0, AcademicYear::count());
    }

    #[DataProvider('invalidYears')]
    public function test_year_is_validated_on_update(mixed $value, string $message): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2026]);

        $this->actingAs($admin)->put("/academic-years/{$year->id}", ['year' => $value])
            ->assertSessionHasErrors(['year' => $message]);

        $this->assertSame(2026, $year->fresh()->year);
    }

    public function test_year_limits_are_accepted(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/academic-years', ['year' => '2000'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/academic-years', ['year' => '2100'])->assertSessionHasNoErrors();

        $this->assertSame(2, AcademicYear::count());
    }

    public function test_duplicate_year_is_rejected_and_the_own_year_is_not_a_duplicate(): void
    {
        $admin = $this->administrator();
        AcademicYear::factory()->create(['year' => 2026]);
        $other = AcademicYear::factory()->create(['year' => 2027]);

        $this->actingAs($admin)->from('/academic-years/create')->post('/academic-years', ['year' => '2026'])
            ->assertRedirect('/academic-years/create')
            ->assertSessionHasErrors(['year' => 'Ya existe un año académico con este año.'])
            ->assertSessionHasInput('year', '2026');
        $this->assertSame(2, AcademicYear::count());

        $this->actingAs($admin)->put("/academic-years/{$other->id}", ['year' => '2026'])
            ->assertSessionHasErrors(['year' => 'Ya existe un año académico con este año.']);
        $this->assertSame(2027, $other->fresh()->year);

        $this->actingAs($admin)->put("/academic-years/{$other->id}", ['year' => '2027'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('academic-years.index'));
    }

    public function test_year_with_surrounding_spaces_is_accepted(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/academic-years', ['year' => ' 2027 '])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('academic_years', ['year' => 2027]);
    }

    public function test_deactivate_and_activate_change_the_state_without_deleting(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();

        $this->actingAs($admin)->patch("/academic-years/{$year->id}/deactivate")
            ->assertRedirect(route('academic-years.index'))
            ->assertSessionHas('status', 'Año académico desactivado correctamente.');
        $this->assertFalse($year->fresh()->is_active);
        $this->actingAs($admin)->get('/academic-years')->assertSee('Inactivo')->assertSee('Reactivar');

        $this->actingAs($admin)->patch("/academic-years/{$year->id}/activate")
            ->assertRedirect(route('academic-years.index'))
            ->assertSessionHas('status', 'Año académico reactivado correctamente.');
        $this->assertTrue($year->fresh()->is_active);
        $this->assertSame(1, AcademicYear::count());
    }

    public function test_update_does_not_change_the_active_state(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->inactive()->create(['year' => 2026]);

        $this->actingAs($admin)->put("/academic-years/{$year->id}", ['year' => '2027', 'is_active' => '1']);

        $this->assertFalse($year->fresh()->is_active);
    }

    public function test_the_active_scope_excludes_inactive_years(): void
    {
        $active = AcademicYear::factory()->create();
        AcademicYear::factory()->inactive()->create();

        $this->assertSame([$active->id], AcademicYear::active()->pluck('id')->all());
    }

    public function test_there_is_no_delete_route(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();

        $this->actingAs($admin)->delete("/academic-years/{$year->id}")->assertStatus(405);
        $this->actingAs($admin)->delete('/academic-years')->assertStatus(405);
        $this->assertSame(1, AcademicYear::count());
    }

    private function insertCompetingYear(int $year): void
    {
        DB::table('academic_years')->insert(['year' => $year, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_store_race_on_the_unique_year_returns_a_validation_error_instead_of_a_server_error(): void
    {
        $admin = $this->administrator();
        AcademicYear::creating(fn (AcademicYear $year) => $this->insertCompetingYear((int) $year->year));

        try {
            $this->actingAs($admin)->from('/academic-years/create')->post('/academic-years', ['year' => '2027'])
                ->assertRedirect('/academic-years/create')
                ->assertSessionHasErrors(['year' => 'Ya existe un año académico con este año.'])
                ->assertSessionHasInput('year', '2027');
        } finally {
            AcademicYear::flushEventListeners();
        }

        $this->assertSame(1, AcademicYear::where('year', 2027)->count());
    }

    public function test_update_race_on_the_unique_year_returns_a_validation_error_instead_of_a_server_error(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2026]);
        AcademicYear::updating(function (AcademicYear $changing): void {
            if ((int) $changing->year === 2028) {
                $this->insertCompetingYear(2028);
            }
        });

        try {
            $this->actingAs($admin)->from("/academic-years/{$year->id}/edit")->put("/academic-years/{$year->id}", ['year' => '2028'])
                ->assertRedirect("/academic-years/{$year->id}/edit")
                ->assertSessionHasErrors(['year' => 'Ya existe un año académico con este año.']);
        } finally {
            AcademicYear::flushEventListeners();
        }

        $this->assertSame(1, AcademicYear::where('year', 2028)->count());
        $this->assertSame(2026, $year->fresh()->year);
    }

    public function test_a_year_with_enrollments_cannot_change_its_number(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2026]);
        Enrollment::factory()->create(['academic_year_id' => $year->id]);

        $this->actingAs($admin)->from("/academic-years/{$year->id}/edit")->put("/academic-years/{$year->id}", ['year' => '2027'])
            ->assertRedirect("/academic-years/{$year->id}/edit")
            ->assertSessionHasErrors(['year' => 'No se puede cambiar un año que ya tiene matrículas. Desactívelo y cree otro año.']);

        $this->assertSame(2026, $year->fresh()->year);
    }

    public function test_a_year_with_enrollments_accepts_its_own_number_and_can_be_deactivated(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2026]);
        Enrollment::factory()->create(['academic_year_id' => $year->id]);

        $this->actingAs($admin)->put("/academic-years/{$year->id}", ['year' => '2026'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('academic-years.index'));
        $this->actingAs($admin)->put("/academic-years/{$year->id}", ['year' => ' 2026 '])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->patch("/academic-years/{$year->id}/deactivate")->assertRedirect(route('academic-years.index'));

        $this->assertSame(2026, $year->fresh()->year);
        $this->assertFalse($year->fresh()->is_active);
    }

    public function test_a_year_without_enrollments_can_still_change_its_number_even_if_another_year_has_enrollments(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2026]);
        Enrollment::factory()->create();

        $this->actingAs($admin)->put("/academic-years/{$year->id}", ['year' => '2030'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2030, $year->fresh()->year);
        $this->assertTrue($year->enrollments()->doesntExist());
    }
}
