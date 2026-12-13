<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_initial_roles_and_permissions_are_idempotent_and_every_role_has_all_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(3, Role::count());
        $this->assertSame(34, Permission::count());
        $admin = User::factory()->create()->assignRole('Administrador');
        $director = User::factory()->create()->assignRole('Directora');
        $cashier = User::factory()->create()->assignRole('Cajero');

        $permissions = ['dashboard.view', 'users.view', 'users.create', 'users.update', 'users.deactivate', 'students.view', 'students.create', 'students.update', 'catalogs.manage', 'enrollments.view', 'enrollments.create', 'enrollments.update', 'fees.manage', 'charges.view', 'charges.create', 'charges.void', 'payments.create', 'receipts.view', 'receipts.void', 'reports.view', 'reports.income', 'reports.export', 'reports.filter-cashier', 'academic-results.manage', 'enrollment-transition.prepare', 'enrollment-transition.confirm', 'subsedes.manage', 'subsede-contributions.view', 'subsede-contributions.create', 'subsede-contributions.void', 'sales.create', 'document-requests.view', 'document-requests.create', 'document-requests.verify'];

        $this->assertCount(34, $permissions);

        foreach ($permissions as $permission) {
            $this->assertTrue($admin->can($permission), $permission);
        }

        foreach ([$director, $cashier] as $user) {
            foreach ($permissions as $permission) {
                $this->assertTrue($user->can($permission), $permission);
            }
        }
    }

    public function test_director_and_cashier_can_enter_the_main_modules(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach (['Directora', 'Cajero'] as $role) {
            $user = User::factory()->create()->assignRole($role);

            foreach (['/panel', '/students', '/users', '/receipts', '/reportes', '/reportes/ingresos-diarios'] as $uri) {
                $this->actingAs($user)->get($uri)->assertOk();
            }
        }
    }

    public function test_database_seeder_only_creates_roles_and_permissions(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(3, Role::count());
        $this->assertSame(34, Permission::count());
        $this->assertSame(0, User::count());
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.']);
        $this->assertGuest();
    }

    public function test_inactive_session_is_invalidated_on_next_protected_request(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->actingAs($user)->withSession(['private_data' => 'example'])->get('/panel')
            ->assertRedirect('/login')->assertSessionMissing('private_data');
        $this->assertGuest();
    }

    public function test_existing_session_is_invalidated_after_the_account_is_deactivated(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Cajero');
        $this->actingAs($user)->get('/panel')->assertOk();
        $user->is_active = false;
        $user->save();

        $this->get('/panel')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_dashboard_requires_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/panel')->assertForbidden();
    }
}
