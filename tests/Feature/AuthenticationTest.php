<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_can_view_the_login_form(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Iniciar sesión')
            ->assertSee('Correo electrónico');
    }

    public function test_welcome_page_links_to_the_administrative_page_for_authenticated_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('href="'.route('dashboard').'"', false);
    }

    public function test_guests_are_redirected_to_login_from_the_administrative_page(): void
    {
        $this->get('/panel')->assertRedirect('/login');
    }

    public function test_existing_users_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/panel');
        $this->assertAuthenticatedAs($user);
    }

    public function test_users_return_to_the_page_they_were_trying_to_access(): void
    {
        $user = User::factory()->create();

        $response = $this->withSession(['url.intended' => url('/panel')])->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/panel');
        $this->assertAuthenticatedAs($user);
    }

    public function test_incorrect_password_is_rejected_without_flashing_it(): void
    {
        $user = User::factory()->create();

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'incorrecta',
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.'])
            ->assertSessionMissingInput('password');
        $this->assertGuest();
    }

    public function test_unknown_email_receives_the_same_invalid_credentials_message(): void
    {
        $response = $this->from('/login')->post('/login', [
            'email' => 'no-existe@example.com',
            'password' => 'incorrecta',
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.']);
        $this->assertGuest();
    }

    public function test_email_and_password_are_required(): void
    {
        $response = $this->from('/login')->post('/login', []);

        $response->assertRedirect('/login')->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_email_must_have_a_valid_format(): void
    {
        $response = $this->from('/login')->post('/login', [
            'email' => 'correo-invalido',
            'password' => 'password',
        ]);

        $response->assertRedirect('/login')->assertSessionHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_authenticated_user_can_view_the_administrative_page(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create(['name' => '<script>alert(1)</script>'])->assignRole('Cajero');

        $this->actingAs($user)->get('/panel')
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_authenticated_users_can_log_out(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->withSession(['private_data' => 'example'])->post('/logout');

        $response->assertRedirect('/login')->assertSessionMissing('private_data');
        $this->assertGuest();
    }

    public function test_repeated_login_attempts_are_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['email' => 'no-existe@example.com', 'password' => 'incorrecta']);
        }

        $response = $this->post('/login', [
            'email' => 'no-existe@example.com',
            'password' => 'incorrecta',
        ]);

        $response->assertTooManyRequests();
        $this->assertGuest();
    }
}
