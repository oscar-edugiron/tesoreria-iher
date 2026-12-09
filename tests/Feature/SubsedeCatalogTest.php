<?php

namespace Tests\Feature;

use App\Models\Subsede;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class SubsedeCatalogTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_the_administrator_creates_a_subsede(): void
    {
        $this->actingAs($this->administrator())
            ->post(route('subsedes.store'), ['name' => '  El   Triunfo ', 'municipality' => 'El Triunfo', 'treasurer_name' => 'Ana Pérez', 'phone' => '9999-0000'])
            ->assertRedirect(route('subsedes.index'))
            ->assertSessionHas('status');

        $subsede = Subsede::firstOrFail();
        $this->assertSame('El Triunfo', $subsede->name);
        $this->assertSame('El Triunfo', $subsede->municipality);
        $this->assertSame('Ana Pérez', $subsede->treasurer_name);
        $this->assertTrue($subsede->is_active);
    }

    public function test_optional_fields_may_be_empty_and_become_null(): void
    {
        $this->actingAs($this->administrator())
            ->post(route('subsedes.store'), ['name' => 'Marcovia', 'municipality' => '', 'treasurer_name' => '', 'phone' => ''])
            ->assertSessionHasNoErrors();

        $subsede = Subsede::firstOrFail();
        $this->assertNull($subsede->municipality);
        $this->assertNull($subsede->treasurer_name);
        $this->assertNull($subsede->phone);
    }

    public function test_validation_rules(): void
    {
        $admin = $this->administrator();
        Subsede::factory()->create(['name' => 'Duplicada']);

        $this->actingAs($admin)->post(route('subsedes.store'), ['name' => ''])->assertSessionHasErrors(['name' => 'El nombre es obligatorio.']);
        $this->actingAs($admin)->post(route('subsedes.store'), ['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('subsedes.store'), ['name' => 'Duplicada'])->assertSessionHasErrors(['name' => 'Ya existe una subsede con este nombre.']);
        $this->actingAs($admin)->post(route('subsedes.store'), ['name' => 'X', 'municipality' => str_repeat('a', 101)])->assertSessionHasErrors('municipality');
        $this->actingAs($admin)->post(route('subsedes.store'), ['name' => 'X', 'treasurer_name' => str_repeat('a', 151)])->assertSessionHasErrors('treasurer_name');
        $this->actingAs($admin)->post(route('subsedes.store'), ['name' => 'X', 'phone' => str_repeat('1', 21)])->assertSessionHasErrors('phone');
        $this->assertSame(1, Subsede::count());
    }

    public function test_update_keeps_its_own_name_and_rejects_another_existing_one(): void
    {
        $admin = $this->administrator();
        $subsede = Subsede::factory()->create(['name' => 'Uno']);
        Subsede::factory()->create(['name' => 'Dos']);

        $this->actingAs($admin)->put(route('subsedes.update', $subsede), ['name' => 'Uno', 'phone' => '1234'])->assertRedirect(route('subsedes.index'));
        $this->assertSame('1234', $subsede->fresh()->phone);

        $this->actingAs($admin)->put(route('subsedes.update', $subsede), ['name' => 'Dos'])->assertSessionHasErrors('name');
    }

    public function test_deactivate_and_activate(): void
    {
        $admin = $this->administrator();
        $subsede = Subsede::factory()->create();

        $this->actingAs($admin)->patch(route('subsedes.deactivate', $subsede))->assertRedirect(route('subsedes.index'));
        $this->assertFalse($subsede->fresh()->is_active);

        $this->actingAs($admin)->patch(route('subsedes.activate', $subsede))->assertRedirect(route('subsedes.index'));
        $this->assertTrue($subsede->fresh()->is_active);
    }

    public function test_the_list_and_forms_render(): void
    {
        $admin = $this->administrator();
        $subsede = Subsede::factory()->create(['name' => 'Pespire']);

        $this->actingAs($admin)->get(route('subsedes.index'))->assertOk()->assertSee('Pespire')->assertSee('Desactivar');
        $this->actingAs($admin)->get(route('subsedes.create'))->assertOk()->assertSee('name="name"', false);
        $this->actingAs($admin)->get(route('subsedes.edit', $subsede))->assertOk()->assertSee('value="Pespire"', false);
        $this->actingAs($admin)->get(route('subsedes.home'))->assertOk()->assertSee('Entregas de subsedes')->assertSee('Catálogo de subsedes');
    }

    public function test_every_route_is_forbidden_without_the_permission(): void
    {
        $user = $this->userWith(['subsede-contributions.view', 'subsede-contributions.create', 'dashboard.view']);
        $subsede = Subsede::factory()->create();

        $this->actingAs($user)->get(route('subsedes.index'))->assertForbidden();
        $this->actingAs($user)->get(route('subsedes.create'))->assertForbidden();
        $this->actingAs($user)->post(route('subsedes.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($user)->get(route('subsedes.edit', $subsede))->assertForbidden();
        $this->actingAs($user)->put(route('subsedes.update', $subsede), ['name' => 'X'])->assertForbidden();
        $this->actingAs($user)->patch(route('subsedes.deactivate', $subsede))->assertForbidden();
        $this->actingAs($user)->patch(route('subsedes.activate', $subsede))->assertForbidden();
        $this->assertSame(1, Subsede::count());
        $this->assertTrue($subsede->fresh()->is_active);
    }

    public function test_the_module_home_needs_one_of_the_two_permissions(): void
    {
        $this->actingAs($this->userWith(['dashboard.view']))->get(route('subsedes.home'))->assertForbidden();
        $this->actingAs($this->userWith(['subsedes.manage']))->get(route('subsedes.home'))->assertOk()->assertSee('Catálogo de subsedes')->assertDontSee('Entregas de subsedes');
        $this->actingAs($this->userWith(['subsede-contributions.view']))->get(route('subsedes.home'))->assertOk()->assertSee('Entregas de subsedes')->assertDontSee('Catálogo de subsedes');
    }

    public function test_guests_are_sent_to_login_and_bad_ids_are_not_found(): void
    {
        $this->get(route('subsedes.index'))->assertRedirect('/login');
        $this->actingAs($this->administrator())->get('/subsedes/catalogo/abc/editar')->assertNotFound();
        $this->actingAs($this->administrator())->get('/subsedes/catalogo/999999/editar')->assertNotFound();
    }
}
