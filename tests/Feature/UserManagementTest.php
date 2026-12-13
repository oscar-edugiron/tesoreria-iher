<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    public function test_administrator_can_list_users_and_view_forms(): void
    {
        $admin = $this->administrator();
        $user = User::factory()->create(['name' => '<script>alert(1)</script>'])->assignRole('Cajero');

        $this->actingAs($admin)->get('/users')->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->actingAs($admin)->get('/users/create')->assertOk();
        $this->actingAs($admin)->get('/users/'.$user->id.'/edit')->assertOk();
    }

    public function test_administrator_can_create_a_user_with_one_role_and_hashed_password(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/users', [
            'name' => 'María López', 'email' => 'maria@example.com', 'role' => 'Cajero',
            'password' => 'password-segura', 'password_confirmation' => 'password-segura', 'is_active' => false,
        ])->assertRedirect('/users');

        $user = User::where('email', 'maria@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('password-segura', $user->password));
        $this->assertTrue($user->is_active);
        $this->assertSame(['Cajero'], $user->getRoleNames()->all());
    }

    public function test_creation_rejects_invalid_fields_and_duplicate_email(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->from('/users/create')->post('/users', [
            'name' => '', 'email' => $admin->email, 'role' => 'inventado',
            'password' => 'abc', 'password_confirmation' => 'distinta',
        ])->assertRedirect('/users/create')->assertSessionHasErrors([
            'name' => 'El nombre es obligatorio.',
            'email' => 'El correo electrónico ya está registrado.',
            'role' => 'Seleccione un rol válido.',
            'password',
        ]);
        $this->assertSame(1, User::count());
    }

    public function test_administrator_can_edit_user_details_and_role(): void
    {
        $admin = $this->administrator();
        $user = User::factory()->create()->assignRole('Cajero');
        $oldPassword = $user->password;

        $this->actingAs($admin)->put('/users/'.$user->id, [
            'name' => 'Nuevo nombre', 'email' => 'nuevo@example.com', 'role' => 'Directora', 'password' => 'ignored',
        ])->assertRedirect('/users');

        $user->refresh();
        $this->assertSame('Nuevo nombre', $user->name);
        $this->assertSame('nuevo@example.com', $user->email);
        $this->assertSame($oldPassword, $user->password);
        $this->assertSame(['Directora'], $user->getRoleNames()->all());
    }

    public function test_edit_rejects_duplicate_email_and_invalid_role(): void
    {
        $admin = $this->administrator();
        $user = User::factory()->create()->assignRole('Cajero');

        $this->actingAs($admin)->from('/users/'.$user->id.'/edit')->put('/users/'.$user->id, [
            'name' => '', 'email' => $admin->email, 'role' => 'no-existe',
        ])->assertSessionHasErrors(['name', 'email', 'role']);
        $this->assertSame(['Cajero'], $user->fresh()->getRoleNames()->all());
    }

    public function test_administrator_can_deactivate_another_user_without_deleting_it(): void
    {
        $admin = $this->administrator();
        $user = User::factory()->create()->assignRole('Cajero');

        $this->actingAs($admin)->patch('/users/'.$user->id.'/deactivate')->assertRedirect('/users');

        $this->assertModelExists($user);
        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_administrator_cannot_deactivate_own_account(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->from('/users')->patch('/users/'.$admin->id.'/deactivate')
            ->assertRedirect('/users')->assertSessionHasErrors();
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_last_active_administrator_cannot_be_demoted(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->from('/users/'.$admin->id.'/edit')->put('/users/'.$admin->id, [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'Cajero',
        ])->assertSessionHasErrors(['role']);
        $this->assertTrue($admin->fresh()->hasRole('Administrador'));
    }

    public function test_last_active_administrator_cannot_be_deactivated_by_an_authorized_non_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = $this->administrator();
        $operator = User::factory()->create();
        $operator->givePermissionTo('users.deactivate');

        $this->actingAs($operator)->from('/users')->patch('/users/'.$admin->id.'/deactivate')
            ->assertRedirect('/users')->assertSessionHasErrors(['user']);

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_user_with_only_create_permission_cannot_edit_or_deactivate_users(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $operator = User::factory()->create();
        $operator->givePermissionTo('users.create');
        $target = User::factory()->create()->assignRole('Directora');

        $this->actingAs($operator)->get('/users/create')->assertOk();
        $this->actingAs($operator)->put('/users/'.$target->id, [])->assertForbidden();
        $this->actingAs($operator)->patch('/users/'.$target->id.'/deactivate')->assertForbidden();

        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_administrator_can_demote_another_administrator_if_one_remains(): void
    {
        $admin = $this->administrator();
        $other = User::factory()->create()->assignRole('Administrador');

        $this->actingAs($admin)->put('/users/'.$other->id, [
            'name' => $other->name, 'email' => $other->email, 'role' => 'Cajero',
        ])->assertRedirect('/users');
        $this->assertTrue($other->fresh()->hasRole('Cajero'));
    }

    public function test_users_without_permission_cannot_manage_users(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $target = User::factory()->create()->assignRole('Cajero');

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {
            $this->actingAs($user)->get('/users')->assertForbidden();
            $this->actingAs($user)->get('/users/create')->assertForbidden();
            $this->actingAs($user)->get('/users/'.$target->id.'/edit')->assertForbidden();
            $this->actingAs($user)->post('/users', [])->assertForbidden();
            $this->actingAs($user)->put('/users/'.$target->id, [])->assertForbidden();
            $this->actingAs($user)->patch('/users/'.$target->id.'/deactivate')->assertForbidden();
        }
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_guest_is_redirected_to_login_for_user_management(): void
    {
        $this->get('/users')->assertRedirect('/login');
    }
}
