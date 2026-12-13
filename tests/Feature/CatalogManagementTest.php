<?php

namespace Tests\Feature;

use App\Models\Career;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Clave, modelo, tabla, título del listado, singular con mayúscula,
     * singular en minúscula, artículo indefinido y terminación de género.
     *
     * @return array<string, array{string, class-string<Model>, string, string, string, string, string, string}>
     */
    public static function catalogs(): array
    {
        return [
            'grados' => ['grades', Grade::class, 'grades', 'Grados', 'Grado', 'grado', 'un', 'o'],
            'carreras' => ['careers', Career::class, 'careers', 'Carreras', 'Carrera', 'carrera', 'una', 'a'],
            'jornadas' => ['shifts', Shift::class, 'shifts', 'Jornadas', 'Jornada', 'jornada', 'una', 'a'],
            'secciones' => ['sections', Section::class, 'sections', 'Secciones', 'Sección', 'sección', 'una', 'a'],
        ];
    }

    /**
     * @return array<string, array{string, class-string<Model>}>
     */
    public static function catalogModels(): array
    {
        return array_map(fn (array $catalog): array => [$catalog[0], $catalog[1]], self::catalogs());
    }

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    /**
     * Valores válidos para enviar el formulario de un catálogo.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validData(string $catalog, array $overrides = []): array
    {
        $data = ['name' => 'Nombre de prueba'];

        if ($catalog === 'grades') {
            $data['sort_order'] = '3';
        }

        return array_merge($data, $overrides);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function insertCompetingRow(string $model, string $name): void
    {
        DB::table((new $model)->getTable())->insert([
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return list<array{string, string}>
     */
    private function protectedRoutes(string $catalog, int $id): array
    {
        return [
            ['get', "/catalogs/{$catalog}"],
            ['get', "/catalogs/{$catalog}/create"],
            ['post', "/catalogs/{$catalog}"],
            ['get', "/catalogs/{$catalog}/{$id}/edit"],
            ['put', "/catalogs/{$catalog}/{$id}"],
            ['patch', "/catalogs/{$catalog}/{$id}/deactivate"],
            ['patch', "/catalogs/{$catalog}/{$id}/activate"],
        ];
    }

    #[DataProvider('catalogModels')]
    public function test_guest_is_redirected_to_login_on_every_route(string $catalog, string $model): void
    {
        $this->get('/catalogs')->assertRedirect('/login');

        foreach ($this->protectedRoutes($catalog, 1) as [$method, $uri]) {
            $this->{$method}($uri)->assertRedirect('/login');
        }
    }

    #[DataProvider('catalogModels')]
    public function test_users_without_permission_get_forbidden_on_every_route(string $catalog, string $model): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $item = $model::factory()->create();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {
            $this->actingAs($user)->get('/catalogs')->assertForbidden();

            foreach ($this->protectedRoutes($catalog, $item->id) as [$method, $uri]) {
                $this->actingAs($user)->{$method}($uri)->assertForbidden();
            }
        }

        $this->assertSame($item->name, $item->fresh()->name);
        $this->assertTrue($item->fresh()->is_active);
    }

    #[DataProvider('catalogModels')]
    public function test_inactive_account_cannot_create_or_edit(string $catalog, string $model): void
    {
        $admin = $this->administrator();
        $item = $model::factory()->create(['name' => 'Original']);
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => 'Nuevo']))->assertRedirect('/login');
        $this->assertGuest();

        $this->actingAs($admin)->put("/catalogs/{$catalog}/{$item->id}", $this->validData($catalog, ['name' => 'Cambiado']))->assertRedirect('/login');
        $this->assertGuest();

        $this->assertSame(1, $model::count());
        $this->assertSame('Original', $item->fresh()->name);
    }

    public function test_unknown_catalog_key_gives_404_on_every_route(): void
    {
        $admin = $this->administrator();

        foreach (['otros', 'academic_years', 'students'] as $key) {
            foreach ($this->protectedRoutes($key, 1) as [$method, $uri]) {
                $this->actingAs($admin)->{$method}($uri)->assertNotFound();
            }
        }
    }

    #[DataProvider('catalogModels')]
    public function test_nonexistent_id_gives_404(string $catalog, string $model): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get("/catalogs/{$catalog}/999/edit")->assertNotFound();
        $this->actingAs($admin)->put("/catalogs/{$catalog}/999", $this->validData($catalog))->assertNotFound();
        $this->actingAs($admin)->patch("/catalogs/{$catalog}/999/deactivate")->assertNotFound();
        $this->actingAs($admin)->patch("/catalogs/{$catalog}/999/activate")->assertNotFound();
        $this->actingAs($admin)->get("/catalogs/{$catalog}/abc/edit")->assertNotFound();
    }

    public function test_home_lists_the_five_catalogs_and_a_link_back_to_the_dashboard(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/catalogs')->assertOk()
            ->assertSee('Organización académica | Tesorería IHER')
            ->assertSee(route('academic-years.index'), false)
            ->assertSee(route('catalogs.index', 'grades'), false)
            ->assertSee(route('catalogs.index', 'careers'), false)
            ->assertSee(route('catalogs.index', 'shifts'), false)
            ->assertSee(route('catalogs.index', 'sections'), false)
            ->assertSee('Años académicos')
            ->assertSee('Grados')
            ->assertSee('Carreras')
            ->assertSee('Jornadas')
            ->assertSee('Secciones')
            ->assertSee('Volver al panel')
            ->assertSee(route('dashboard'), false);
    }

    public function test_dashboard_shows_the_academic_organization_link_only_with_permission(): void
    {
        $admin = $this->administrator();
        $cashier = User::factory()->create()->givePermissionTo('dashboard.view');

        $this->actingAs($admin)->get('/panel')->assertSee('Organización académica')->assertSee(route('catalogs.home'), false);
        $this->actingAs($cashier)->get('/panel')->assertOk()->assertDontSee('Organización académica')->assertDontSee(route('catalogs.home'), false);
    }

    #[DataProvider('catalogs')]
    public function test_index_shows_an_empty_message_and_a_create_link(string $catalog, string $model, string $table, string $title, string $singular, string $lower): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get("/catalogs/{$catalog}")->assertOk()
            ->assertSee("{$title} | Tesorería IHER")
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee('No hay registros en este catálogo.')
            ->assertSee(route('catalogs.create', $catalog), false)
            ->assertSee(route('catalogs.home'), false);
    }

    #[DataProvider('catalogModels')]
    public function test_index_lists_active_and_inactive_items_ordered_by_name_with_escaped_output(string $catalog, string $model): void
    {
        $admin = $this->administrator();
        $model::factory()->create(['name' => 'Zeta']);
        $model::factory()->create(['name' => 'Beta <b>']);
        $model::factory()->inactive()->create(['name' => 'Alfa']);

        $this->actingAs($admin)->get("/catalogs/{$catalog}")->assertOk()
            ->assertDontSee('No hay registros en este catálogo.')
            ->assertSeeInOrder(['Alfa', 'Inactivo', 'Beta &lt;b&gt;', 'Activo', 'Zeta'], false)
            ->assertDontSee('Beta <b>', false)
            ->assertSee('Reactivar')
            ->assertSee('Desactivar');
    }

    public function test_grades_are_ordered_by_sort_order_and_then_by_name(): void
    {
        $admin = $this->administrator();
        Grade::factory()->create(['name' => 'Aaa Tercero', 'sort_order' => 3]);
        Grade::factory()->create(['name' => 'Zzz Primero', 'sort_order' => 1]);
        Grade::factory()->create(['name' => 'Bbb Segundo B', 'sort_order' => 2]);
        Grade::factory()->create(['name' => 'Aaa Segundo A', 'sort_order' => 2]);

        $this->actingAs($admin)->get('/catalogs/grades')->assertOk()
            ->assertSeeInOrder(['Zzz Primero', 'Aaa Segundo A', 'Bbb Segundo B', 'Aaa Tercero']);
    }

    #[DataProvider('catalogs')]
    public function test_create_form_shows_the_sort_order_field_only_for_grades(string $catalog, string $model, string $table, string $title, string $singular, string $lower): void
    {
        $admin = $this->administrator();

        $response = $this->actingAs($admin)->get("/catalogs/{$catalog}/create")->assertOk()
            ->assertSee('Crear '.$lower.' | Tesorería IHER')
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee('name="name"', false)
            ->assertSee('Cancelar')
            ->assertSee(route('catalogs.store', $catalog), false);

        if ($catalog === 'grades') {
            $response->assertSee('name="sort_order"', false);
        } else {
            $response->assertDontSee('name="sort_order"', false);
        }
    }

    #[DataProvider('catalogs')]
    public function test_store_creates_an_active_item_and_redirects_with_a_status_message(string $catalog, string $model, string $table, string $title, string $singular, string $lower, string $article, string $gender): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => 'Primero']))
            ->assertRedirect(route('catalogs.index', $catalog))
            ->assertSessionHas('status', "{$singular} cread{$gender} correctamente.");

        $this->assertDatabaseHas($table, ['name' => 'Primero', 'is_active' => true]);
        $this->actingAs($admin)->get("/catalogs/{$catalog}")->assertSee("{$singular} cread{$gender} correctamente.");
    }

    public function test_store_saves_the_sort_order_of_a_grade(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/grades', ['name' => 'Séptimo', 'sort_order' => '7'])->assertRedirect(route('catalogs.index', 'grades'));

        $this->assertDatabaseHas('grades', ['name' => 'Séptimo', 'sort_order' => 7]);
    }

    #[DataProvider('catalogs')]
    public function test_edit_form_shows_the_current_values_and_update_saves_them(string $catalog, string $model, string $table, string $title, string $singular, string $lower, string $article, string $gender): void
    {
        $admin = $this->administrator();
        $item = $model::factory()->create(['name' => 'Original']);

        $this->actingAs($admin)->get("/catalogs/{$catalog}/{$item->id}/edit")->assertOk()
            ->assertSee('Editar '.$lower.' | Tesorería IHER')
            ->assertSee('value="Original"', false)
            ->assertSee('Cancelar')
            ->assertSee(route('catalogs.update', [$catalog, $item->id]), false);

        $this->actingAs($admin)->put("/catalogs/{$catalog}/{$item->id}", $this->validData($catalog, ['name' => 'Cambiado']))
            ->assertRedirect(route('catalogs.index', $catalog))
            ->assertSessionHas('status', "{$singular} actualizad{$gender} correctamente.");

        $this->assertSame('Cambiado', $item->fresh()->name);
    }

    public function test_update_saves_the_sort_order_of_a_grade_and_the_edit_form_shows_it(): void
    {
        $admin = $this->administrator();
        $grade = Grade::factory()->create(['name' => 'Sexto', 'sort_order' => 6]);

        $this->actingAs($admin)->get("/catalogs/grades/{$grade->id}/edit")->assertSee('value="6"', false);
        $this->actingAs($admin)->put("/catalogs/grades/{$grade->id}", ['name' => 'Sexto', 'sort_order' => '10'])->assertRedirect(route('catalogs.index', 'grades'));

        $this->assertSame(10, $grade->fresh()->sort_order);
    }

    #[DataProvider('catalogModels')]
    public function test_update_does_not_change_the_active_state(string $catalog, string $model): void
    {
        $admin = $this->administrator();
        $item = $model::factory()->inactive()->create();

        $this->actingAs($admin)->put("/catalogs/{$catalog}/{$item->id}", $this->validData($catalog, ['is_active' => '1']));

        $this->assertFalse($item->fresh()->is_active);
    }

    #[DataProvider('catalogModels')]
    public function test_name_is_required(string $catalog, string $model): void
    {
        $admin = $this->administrator();

        foreach (['', '   ', null] as $name) {
            $this->actingAs($admin)->from("/catalogs/{$catalog}/create")
                ->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => $name]))
                ->assertRedirect("/catalogs/{$catalog}/create")
                ->assertSessionHasErrors(['name' => 'El nombre es obligatorio.']);
        }

        $this->assertSame(0, $model::count());
    }

    #[DataProvider('catalogModels')]
    public function test_name_must_be_text_and_at_most_100_characters(string $catalog, string $model): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => str_repeat('a', 101)]))
            ->assertSessionHasErrors(['name' => 'El nombre no puede superar los 100 caracteres.']);
        $this->actingAs($admin)->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => ['a']]))
            ->assertSessionHasErrors(['name' => 'El nombre debe ser texto.']);
        $this->assertSame(0, $model::count());

        $this->actingAs($admin)->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => str_repeat('a', 100)]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $model::count());
    }

    #[DataProvider('catalogs')]
    public function test_duplicate_name_is_rejected_even_with_another_capitalization(string $catalog, string $model, string $table, string $title, string $singular, string $lower, string $article): void
    {
        $admin = $this->administrator();
        $model::factory()->create(['name' => 'Matutina']);
        $message = "Ya existe {$article} {$lower} con este nombre.";

        foreach (['Matutina', 'MATUTINA', 'matutina', '  Matutina  '] as $name) {
            $this->actingAs($admin)->from("/catalogs/{$catalog}/create")
                ->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => $name]))
                ->assertRedirect("/catalogs/{$catalog}/create")
                ->assertSessionHasErrors(['name' => $message]);
        }

        $this->assertSame(1, $model::count());
    }

    #[DataProvider('catalogModels')]
    public function test_update_rejects_the_name_of_another_item_but_accepts_its_own(string $catalog, string $model): void
    {
        $admin = $this->administrator();
        $model::factory()->create(['name' => 'Existente']);
        $item = $model::factory()->create(['name' => 'Propio']);

        $this->actingAs($admin)->put("/catalogs/{$catalog}/{$item->id}", $this->validData($catalog, ['name' => 'existente']))
            ->assertSessionHasErrors('name');
        $this->assertSame('Propio', $item->fresh()->name);

        $this->actingAs($admin)->put("/catalogs/{$catalog}/{$item->id}", $this->validData($catalog, ['name' => 'Propio']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('catalogs.index', $catalog));

        $this->actingAs($admin)->put("/catalogs/{$catalog}/{$item->id}", $this->validData($catalog, ['name' => 'PROPIO']))
            ->assertSessionHasNoErrors();
        $this->assertSame('PROPIO', $item->fresh()->name);
    }

    #[DataProvider('catalogModels')]
    public function test_extra_spaces_are_trimmed_and_collapsed(string $catalog, string $model): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => "  Primer   \t Año  "]));

        $this->assertDatabaseHas((new $model)->getTable(), ['name' => 'Primer Año']);
    }

    #[DataProvider('catalogModels')]
    public function test_duplicate_check_uses_the_normalized_name(string $catalog, string $model): void
    {
        $admin = $this->administrator();
        $model::factory()->create(['name' => 'Primer Año']);

        $this->actingAs($admin)->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => 'Primer    Año']))
            ->assertSessionHasErrors('name');
        $this->assertSame(1, $model::count());
    }

    #[DataProvider('catalogModels')]
    public function test_what_was_typed_is_kept_after_a_validation_error(string $catalog, string $model): void
    {
        $admin = $this->administrator();
        $model::factory()->create(['name' => 'Repetido']);
        $data = $this->validData($catalog, ['name' => 'Repetido']);

        $this->actingAs($admin)->from("/catalogs/{$catalog}/create")->followingRedirects()
            ->post("/catalogs/{$catalog}", $data)
            ->assertSee('value="Repetido"', false)
            ->assertSee('Ya existe', false);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidSortOrders(): array
    {
        return [
            'vacío' => [''],
            'ausente' => [null],
            'negativo' => ['-1'],
            'demasiado grande' => ['1000'],
            'texto' => ['abc'],
            'decimal' => ['1.5'],
        ];
    }

    #[DataProvider('invalidSortOrders')]
    public function test_grade_sort_order_is_required_and_must_be_an_integer_between_0_and_999(mixed $sortOrder): void
    {
        $admin = $this->administrator();
        $data = ['name' => 'Octavo'];

        if ($sortOrder !== null) {
            $data['sort_order'] = $sortOrder;
        }

        $this->actingAs($admin)->from('/catalogs/grades/create')->post('/catalogs/grades', $data)
            ->assertRedirect('/catalogs/grades/create')
            ->assertSessionHasErrors('sort_order');
        $this->assertSame(0, Grade::count());
    }

    public function test_grade_sort_order_accepts_the_limits(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/grades', ['name' => 'Cero', 'sort_order' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/catalogs/grades', ['name' => 'Tope', 'sort_order' => '999'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('grades', ['name' => 'Cero', 'sort_order' => 0]);
        $this->assertDatabaseHas('grades', ['name' => 'Tope', 'sort_order' => 999]);
    }

    public function test_grade_update_validates_the_sort_order(): void
    {
        $admin = $this->administrator();
        $grade = Grade::factory()->create(['sort_order' => 4]);

        $this->actingAs($admin)->put("/catalogs/grades/{$grade->id}", ['name' => $grade->name, 'sort_order' => '1000'])
            ->assertSessionHasErrors('sort_order');
        $this->assertSame(4, $grade->fresh()->sort_order);
    }

    public function test_the_other_catalogs_ignore_a_sort_order_value(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/careers', ['name' => 'Computación', 'sort_order' => 'abc'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('careers', ['name' => 'Computación']);
    }

    #[DataProvider('catalogs')]
    public function test_deactivate_and_activate_change_the_state_without_deleting(string $catalog, string $model, string $table, string $title, string $singular, string $lower, string $article, string $gender): void
    {
        $admin = $this->administrator();
        $item = $model::factory()->create();

        $this->actingAs($admin)->patch("/catalogs/{$catalog}/{$item->id}/deactivate")
            ->assertRedirect(route('catalogs.index', $catalog))
            ->assertSessionHas('status', "{$singular} desactivad{$gender} correctamente.");
        $this->assertFalse($item->fresh()->is_active);
        $this->assertSame(1, $model::count());

        $this->actingAs($admin)->get("/catalogs/{$catalog}")->assertSee($item->name)->assertSee('Inactivo')->assertSee('Reactivar');

        $this->actingAs($admin)->patch("/catalogs/{$catalog}/{$item->id}/activate")
            ->assertRedirect(route('catalogs.index', $catalog))
            ->assertSessionHas('status', "{$singular} reactivad{$gender} correctamente.");
        $this->assertTrue($item->fresh()->is_active);
        $this->assertSame(1, $model::count());
    }

    #[DataProvider('catalogModels')]
    public function test_the_active_scope_excludes_inactive_items_and_the_factory_state_works(string $catalog, string $model): void
    {
        $active = $model::factory()->create();
        $inactive = $model::factory()->inactive()->create();

        $this->assertTrue($active->is_active);
        $this->assertFalse($inactive->is_active);
        $this->assertSame([$active->id], $model::active()->pluck('id')->all());
        $this->assertCount(2, $model::all());
    }

    #[DataProvider('catalogModels')]
    public function test_there_is_no_delete_route(string $catalog, string $model): void
    {
        $admin = $this->administrator();
        $item = $model::factory()->create();

        $this->actingAs($admin)->delete("/catalogs/{$catalog}/{$item->id}")->assertStatus(405);
        $this->actingAs($admin)->delete("/catalogs/{$catalog}")->assertStatus(405);
        $this->assertSame(1, $model::count());
    }

    #[DataProvider('catalogs')]
    public function test_store_race_on_the_unique_name_returns_a_validation_error_instead_of_a_server_error(string $catalog, string $model, string $table, string $title, string $singular, string $lower, string $article): void
    {
        $admin = $this->administrator();
        $model::creating(fn (Model $item) => $this->insertCompetingRow($model, $item->name));

        try {
            $this->actingAs($admin)->from("/catalogs/{$catalog}/create")
                ->post("/catalogs/{$catalog}", $this->validData($catalog, ['name' => 'Carrera Concurrente']))
                ->assertRedirect("/catalogs/{$catalog}/create")
                ->assertSessionHasErrors(['name' => "Ya existe {$article} {$lower} con este nombre."])
                ->assertSessionHasInput('name', 'Carrera Concurrente');
        } finally {
            $model::flushEventListeners();
        }

        $this->assertSame(1, $model::where('name', 'Carrera Concurrente')->count());
    }

    #[DataProvider('catalogs')]
    public function test_update_race_on_the_unique_name_returns_a_validation_error_instead_of_a_server_error(string $catalog, string $model, string $table, string $title, string $singular, string $lower, string $article): void
    {
        $admin = $this->administrator();
        $item = $model::factory()->create(['name' => 'Original']);
        $model::updating(function (Model $changing) use ($model): void {
            if ($changing->name === 'Carrera Concurrente') {
                $this->insertCompetingRow($model, $changing->name);
            }
        });

        try {
            $this->actingAs($admin)->from("/catalogs/{$catalog}/{$item->id}/edit")
                ->put("/catalogs/{$catalog}/{$item->id}", $this->validData($catalog, ['name' => 'Carrera Concurrente']))
                ->assertRedirect("/catalogs/{$catalog}/{$item->id}/edit")
                ->assertSessionHasErrors(['name' => "Ya existe {$article} {$lower} con este nombre."]);
        } finally {
            $model::flushEventListeners();
        }

        $this->assertSame(1, $model::where('name', 'Carrera Concurrente')->count());
        $this->assertSame('Original', $item->fresh()->name);
    }

    #[DataProvider('catalogModels')]
    public function test_an_id_larger_than_the_integer_range_gives_404_instead_of_a_server_error(string $catalog, string $model): void
    {
        $admin = $this->administrator();
        $id = '99999999999999999999';

        $this->actingAs($admin)->get("/catalogs/{$catalog}/{$id}/edit")->assertNotFound();
        $this->actingAs($admin)->put("/catalogs/{$catalog}/{$id}", $this->validData($catalog))->assertNotFound();
        $this->actingAs($admin)->patch("/catalogs/{$catalog}/{$id}/deactivate")->assertNotFound();
        $this->actingAs($admin)->patch("/catalogs/{$catalog}/{$id}/activate")->assertNotFound();
    }
}
