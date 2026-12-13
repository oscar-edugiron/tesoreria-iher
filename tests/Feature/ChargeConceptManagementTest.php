<?php

namespace Tests\Feature;

use App\Enums\ChargeConceptKind;
use App\Models\ChargeConcept;
use App\Models\Fee;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChargeConceptManagementTest extends TestCase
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
            ['get', '/charge-concepts'],
            ['get', '/charge-concepts/create'],
            ['post', '/charge-concepts'],
            ['get', "/charge-concepts/{$id}/edit"],
            ['put', "/charge-concepts/{$id}"],
            ['patch', "/charge-concepts/{$id}/deactivate"],
            ['patch', "/charge-concepts/{$id}/activate"],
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
        $concept = ChargeConcept::factory()->create();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            foreach ($this->protectedRoutes($concept->id) as [$method, $uri]) {
                $this->actingAs($user)->{$method}($uri)->assertForbidden();
            }
        }

        $this->assertSame(1, ChargeConcept::count());
        $this->assertTrue($concept->fresh()->is_active);
    }

    public function test_inactive_account_cannot_create_or_edit(): void
    {
        $admin = $this->administrator();
        $concept = ChargeConcept::factory()->other()->create(['name' => 'Uniforme']);
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->post('/charge-concepts', ['name' => 'Otro', 'kind' => 'Otro'])->assertRedirect('/login');
        $this->assertGuest();
        $this->actingAs($admin)->put("/charge-concepts/{$concept->id}", ['name' => 'Cambiado'])->assertRedirect('/login');
        $this->assertGuest();

        $this->assertSame(1, ChargeConcept::count());
        $this->assertSame('Uniforme', $concept->fresh()->name);
    }

    public function test_nonexistent_id_gives_404(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/charge-concepts/999/edit')->assertNotFound();
        $this->actingAs($admin)->put('/charge-concepts/999', ['name' => 'X'])->assertNotFound();
        $this->actingAs($admin)->patch('/charge-concepts/999/deactivate')->assertNotFound();
        $this->actingAs($admin)->patch('/charge-concepts/999/activate')->assertNotFound();
    }

    public function test_there_is_no_delete_route(): void
    {
        $admin = $this->administrator();
        $concept = ChargeConcept::factory()->create();

        $this->actingAs($admin)->delete("/charge-concepts/{$concept->id}")->assertStatus(405);
        $this->assertSame(1, ChargeConcept::count());
    }

    public function test_the_table_starts_empty_and_index_shows_an_empty_message(): void
    {
        $admin = $this->administrator();

        $this->assertSame(0, ChargeConcept::count());
        $this->actingAs($admin)->get('/charge-concepts')->assertOk()
            ->assertSee('Conceptos de cobro | Tesorería IHER')
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee('No hay conceptos de cobro registrados.')
            ->assertSee(route('charge-concepts.create'), false)
            ->assertSee(route('dashboard'), false)
            ->assertSee('Volver al panel');
    }

    public function test_index_lists_name_kind_and_status_including_inactive_ones(): void
    {
        $admin = $this->administrator();
        ChargeConcept::factory()->monthly()->create(['name' => 'Mensualidad regular']);
        ChargeConcept::factory()->other()->inactive()->create(['name' => 'Constancia']);

        $this->actingAs($admin)->get('/charge-concepts')->assertOk()
            ->assertSee('Mensualidad regular')
            ->assertSee('Mensualidad</td>', false)
            ->assertSee('Constancia')
            ->assertSee('Inactivo')
            ->assertSee('Activo')
            ->assertSee('Reactivar')
            ->assertSee('Desactivar');
    }

    public function test_create_form_and_store(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/charge-concepts/create')->assertOk()
            ->assertSee('Crear concepto de cobro | Tesorería IHER')
            ->assertSee('name="name"', false)
            ->assertSee('name="kind"', false)
            ->assertSee('Matrícula')
            ->assertSee('Mensualidad')
            ->assertSee('Libros')
            ->assertSee('Otro')
            ->assertSee('Cancelar');

        $this->actingAs($admin)->post('/charge-concepts', ['name' => '  Mensualidad   general ', 'kind' => 'Mensualidad'])
            ->assertRedirect(route('charge-concepts.index'))
            ->assertSessionHas('status', 'Concepto de cobro creado correctamente.');

        $this->assertDatabaseHas('charge_concepts', ['name' => 'Mensualidad general', 'kind' => 'Mensualidad', 'is_active' => true]);
        $this->assertSame(ChargeConceptKind::Monthly, ChargeConcept::first()->kind);
    }

    public function test_edit_form_shows_the_kind_as_text_and_update_changes_only_the_name(): void
    {
        $admin = $this->administrator();
        $concept = ChargeConcept::factory()->books()->create(['name' => 'Libros 2027']);

        $this->actingAs($admin)->get("/charge-concepts/{$concept->id}/edit")->assertOk()
            ->assertSee('Editar concepto de cobro | Tesorería IHER')
            ->assertSee('value="Libros 2027"', false)
            ->assertSee('Libros')
            ->assertDontSee('name="kind"', false);

        $this->actingAs($admin)->put("/charge-concepts/{$concept->id}", ['name' => 'Libros de texto'])
            ->assertRedirect(route('charge-concepts.index'))
            ->assertSessionHas('status', 'Concepto de cobro actualizado correctamente.');

        $this->assertSame('Libros de texto', $concept->fresh()->name);
    }

    public function test_the_kind_cannot_change_on_update_even_if_sent(): void
    {
        $admin = $this->administrator();
        $concept = ChargeConcept::factory()->books()->create(['name' => 'Libros']);

        $this->actingAs($admin)->put("/charge-concepts/{$concept->id}", ['name' => 'Libros', 'kind' => 'Otro', 'is_active' => '0'])
            ->assertSessionHasNoErrors();

        $fresh = $concept->fresh();
        $this->assertSame(ChargeConceptKind::Books, $fresh->kind);
        $this->assertTrue($fresh->is_active);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidNames(): array
    {
        return [
            'vacío' => ['', 'El nombre es obligatorio.'],
            'solo espacios' => ['   ', 'El nombre es obligatorio.'],
            'demasiado largo' => [str_repeat('a', 101), 'El nombre no puede superar los 100 caracteres.'],
            'arreglo' => [['x'], 'El nombre debe ser texto.'],
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_name_is_validated_on_store(mixed $value, string $message): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->from('/charge-concepts/create')->post('/charge-concepts', ['name' => $value, 'kind' => 'Otro'])
            ->assertRedirect('/charge-concepts/create')
            ->assertSessionHasErrors(['name' => $message]);

        $this->assertSame(0, ChargeConcept::count());
    }

    #[DataProvider('invalidNames')]
    public function test_name_is_validated_on_update(mixed $value, string $message): void
    {
        $admin = $this->administrator();
        $concept = ChargeConcept::factory()->other()->create(['name' => 'Uniforme']);

        $this->actingAs($admin)->put("/charge-concepts/{$concept->id}", ['name' => $value])
            ->assertSessionHasErrors(['name' => $message]);

        $this->assertSame('Uniforme', $concept->fresh()->name);
    }

    public function test_a_name_of_exactly_100_characters_is_accepted(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/charge-concepts', ['name' => str_repeat('a', 100), 'kind' => 'Otro'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ChargeConcept::count());
    }

    public function test_duplicate_name_is_rejected_also_with_other_capitalization(): void
    {
        $admin = $this->administrator();
        ChargeConcept::factory()->other()->create(['name' => 'Uniforme']);

        foreach (['Uniforme', 'uniforme', 'UNIFORME', '  Uniforme  '] as $name) {
            $this->actingAs($admin)->from('/charge-concepts/create')->post('/charge-concepts', ['name' => $name, 'kind' => 'Otro'])
                ->assertRedirect('/charge-concepts/create')
                ->assertSessionHasErrors(['name' => 'Ya existe un concepto de cobro con este nombre.']);
        }

        $this->assertSame(1, ChargeConcept::count());
    }

    public function test_update_rejects_another_concepts_name_but_accepts_its_own(): void
    {
        $admin = $this->administrator();
        ChargeConcept::factory()->other()->create(['name' => 'Uniforme']);
        $concept = ChargeConcept::factory()->other()->create(['name' => 'Constancia']);

        $this->actingAs($admin)->put("/charge-concepts/{$concept->id}", ['name' => 'uniforme'])
            ->assertSessionHasErrors(['name' => 'Ya existe un concepto de cobro con este nombre.']);
        $this->assertSame('Constancia', $concept->fresh()->name);

        $this->actingAs($admin)->put("/charge-concepts/{$concept->id}", ['name' => 'Constancia'])
            ->assertSessionHasNoErrors();
    }

    public function test_invalid_or_missing_kind_is_rejected_on_store(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/charge-concepts', ['name' => 'Algo'])
            ->assertSessionHasErrors(['kind' => 'Seleccione el tipo de concepto.']);
        $this->actingAs($admin)->post('/charge-concepts', ['name' => 'Algo', 'kind' => 'Inventado'])
            ->assertSessionHasErrors(['kind' => 'Seleccione un tipo de concepto válido.']);
        $this->actingAs($admin)->post('/charge-concepts', ['name' => 'Algo', 'kind' => ['Otro']])
            ->assertSessionHasErrors('kind');

        $this->assertSame(0, ChargeConcept::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function uniqueKinds(): array
    {
        return ['Matrícula' => ['Matrícula'], 'Mensualidad' => ['Mensualidad'], 'Libros' => ['Libros']];
    }

    #[DataProvider('uniqueKinds')]
    public function test_a_second_concept_of_a_unique_kind_is_rejected(string $kind): void
    {
        $admin = $this->administrator();
        ChargeConcept::factory()->create(['name' => 'Primero', 'kind' => $kind]);

        $this->actingAs($admin)->from('/charge-concepts/create')->post('/charge-concepts', ['name' => 'Segundo', 'kind' => $kind])
            ->assertRedirect('/charge-concepts/create')
            ->assertSessionHasErrors(['kind' => "Ya existe un concepto de tipo {$kind}."]);

        $this->assertSame(1, ChargeConcept::count());
    }

    public function test_an_inactive_concept_still_blocks_a_second_of_its_unique_kind(): void
    {
        $admin = $this->administrator();
        ChargeConcept::factory()->monthly()->inactive()->create();

        $this->actingAs($admin)->post('/charge-concepts', ['name' => 'Otra mensualidad', 'kind' => 'Mensualidad'])
            ->assertSessionHasErrors(['kind' => 'Ya existe un concepto de tipo Mensualidad.']);
    }

    public function test_many_concepts_of_kind_other_are_allowed(): void
    {
        $admin = $this->administrator();

        foreach (['Uniforme', 'Constancia', 'TES'] as $name) {
            $this->actingAs($admin)->post('/charge-concepts', ['name' => $name, 'kind' => 'Otro'])->assertSessionHasNoErrors();
        }

        $this->assertSame(3, ChargeConcept::where('kind', 'Otro')->count());
    }

    public function test_the_lowercase_form_of_a_kind_is_rejected_as_unknown(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/charge-concepts', ['name' => 'Algo', 'kind' => 'otro'])
            ->assertSessionHasErrors('kind');
    }

    public function test_deactivate_and_activate(): void
    {
        $admin = $this->administrator();
        $concept = ChargeConcept::factory()->create();

        $this->actingAs($admin)->patch("/charge-concepts/{$concept->id}/deactivate")
            ->assertRedirect(route('charge-concepts.index'))
            ->assertSessionHas('status', 'Concepto de cobro desactivado correctamente.');
        $this->assertFalse($concept->fresh()->is_active);

        $this->actingAs($admin)->patch("/charge-concepts/{$concept->id}/activate")
            ->assertRedirect(route('charge-concepts.index'))
            ->assertSessionHas('status', 'Concepto de cobro reactivado correctamente.');
        $this->assertTrue($concept->fresh()->is_active);
    }

    public function test_active_scope_returns_only_active_concepts(): void
    {
        $active = ChargeConcept::factory()->other()->create();
        ChargeConcept::factory()->other()->inactive()->create();

        $this->assertSame([$active->id], ChargeConcept::active()->pluck('id')->all());
    }

    public function test_input_is_kept_after_a_validation_error(): void
    {
        $admin = $this->administrator();
        ChargeConcept::factory()->other()->create(['name' => 'Uniforme']);

        $this->actingAs($admin)->from('/charge-concepts/create')->post('/charge-concepts', ['name' => 'Uniforme', 'kind' => 'Libros'])
            ->assertSessionHasInput('name', 'Uniforme')
            ->assertSessionHasInput('kind', 'Libros');

        $this->actingAs($admin)->followingRedirects()->from('/charge-concepts/create')
            ->post('/charge-concepts', ['name' => 'Uniforme', 'kind' => 'Libros'])
            ->assertSee('value="Uniforme"', false)
            ->assertSee('<option value="Libros" selected>', false);
    }

    private function insertCompetingConcept(string $name, string $kind): void
    {
        DB::table('charge_concepts')->insert(['name' => $name, 'kind' => $kind, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_store_race_on_the_name_returns_a_validation_error_instead_of_a_server_error(): void
    {
        $admin = $this->administrator();
        ChargeConcept::creating(fn (ChargeConcept $concept) => $this->insertCompetingConcept('Uniforme', 'Otro'));

        try {
            $this->actingAs($admin)->from('/charge-concepts/create')->post('/charge-concepts', ['name' => 'Uniforme', 'kind' => 'Otro'])
                ->assertRedirect('/charge-concepts/create')
                ->assertSessionHasErrors(['name' => 'Ya existe un concepto de cobro con este nombre.'])
                ->assertSessionHasInput('name', 'Uniforme');
        } finally {
            ChargeConcept::flushEventListeners();
        }

        $this->assertSame(1, ChargeConcept::count());
    }

    public function test_store_race_on_the_unique_kind_returns_a_validation_error_instead_of_a_server_error(): void
    {
        $admin = $this->administrator();
        ChargeConcept::creating(fn (ChargeConcept $concept) => $this->insertCompetingConcept('Mensualidad competidora', 'Mensualidad'));

        try {
            $this->actingAs($admin)->from('/charge-concepts/create')->post('/charge-concepts', ['name' => 'Mensualidad', 'kind' => 'Mensualidad'])
                ->assertRedirect('/charge-concepts/create')
                ->assertSessionHasErrors(['kind' => 'Ya existe un concepto de tipo Mensualidad.']);
        } finally {
            ChargeConcept::flushEventListeners();
        }

        $this->assertSame(1, ChargeConcept::count());
    }

    public function test_update_race_on_the_name_returns_a_validation_error_instead_of_a_server_error(): void
    {
        $admin = $this->administrator();
        $concept = ChargeConcept::factory()->other()->create(['name' => 'Constancia']);
        ChargeConcept::updating(function (ChargeConcept $changing): void {
            if ($changing->name === 'Uniforme') {
                $this->insertCompetingConcept('Uniforme', 'Otro');
            }
        });

        try {
            $this->actingAs($admin)->from("/charge-concepts/{$concept->id}/edit")->put("/charge-concepts/{$concept->id}", ['name' => 'Uniforme'])
                ->assertRedirect("/charge-concepts/{$concept->id}/edit")
                ->assertSessionHasErrors(['name' => 'Ya existe un concepto de cobro con este nombre.']);
        } finally {
            ChargeConcept::flushEventListeners();
        }

        $this->assertSame('Constancia', $concept->fresh()->name);
    }

    public function test_the_database_rejects_a_second_concept_of_the_same_unique_kind(): void
    {
        $this->insertCompetingConcept('Primero', 'Libros');

        $this->expectException(UniqueConstraintViolationException::class);

        $this->insertCompetingConcept('Segundo', 'Libros');
    }

    public function test_the_database_allows_many_concepts_of_kind_other(): void
    {
        $this->insertCompetingConcept('Uno', 'Otro');
        $this->insertCompetingConcept('Dos', 'Otro');

        $this->assertSame(2, ChargeConcept::count());
    }

    public function test_the_database_rejects_an_unknown_kind(): void
    {
        $this->expectException(QueryException::class);

        $this->insertCompetingConcept('Inventado', 'Desconocido');
    }

    public function test_a_concept_with_fees_cannot_be_deleted(): void
    {
        $fee = Fee::factory()->create();

        try {
            $fee->chargeConcept->delete();
            $this->fail('El concepto con tarifas no debería poder borrarse.');
        } catch (QueryException) {
            $this->assertSame(1, ChargeConcept::count());
        }
    }

    public function test_factory_states_create_each_kind(): void
    {
        $this->assertSame(ChargeConceptKind::Enrollment, ChargeConcept::factory()->enrollment()->create()->kind);
        $this->assertSame(ChargeConceptKind::Monthly, ChargeConcept::factory()->monthly()->create()->kind);
        $this->assertSame(ChargeConceptKind::Books, ChargeConcept::factory()->books()->create()->kind);
        $this->assertSame(ChargeConceptKind::Other, ChargeConcept::factory()->other()->create()->kind);
        $this->assertFalse(ChargeConcept::factory()->other()->inactive()->create()->is_active);
    }
}
