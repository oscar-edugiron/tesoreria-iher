<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InitialAdministratorTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_initial_administrator_is_created_with_a_hashed_password(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->artisan('iher:create-initial-admin')
            ->expectsQuestion('Nombre', 'Administración')
            ->expectsQuestion('Correo electrónico', 'admin@example.com')
            ->expectsQuestion('Contraseña', 'a-secure-password')
            ->expectsQuestion('Confirmar contraseña', 'a-secure-password')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('a-secure-password', $user->password));
        $this->assertTrue($user->hasRole('Administrador'));
    }

    public function test_command_refuses_to_create_a_second_administrator(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        User::factory()->create()->assignRole('Administrador');

        $this->artisan('iher:create-initial-admin')->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_command_rejects_existing_email_without_modifying_the_user(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create(['email' => 'existing@example.com']);

        $this->artisan('iher:create-initial-admin')
            ->expectsQuestion('Nombre', 'Administración')
            ->expectsQuestion('Correo electrónico', 'existing@example.com')
            ->expectsQuestion('Contraseña', 'a-secure-password')
            ->expectsQuestion('Confirmar contraseña', 'a-secure-password')
            ->assertFailed();

        $this->assertSame(1, User::count());
        $this->assertFalse($user->fresh()->hasRole('Administrador'));
    }

    public function test_command_rejects_a_password_confirmation_that_does_not_match(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->artisan('iher:create-initial-admin')
            ->expectsQuestion('Nombre', 'Administración')
            ->expectsQuestion('Correo electrónico', 'admin@example.com')
            ->expectsQuestion('Contraseña', 'a-secure-password')
            ->expectsQuestion('Confirmar contraseña', 'incorrecta')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
