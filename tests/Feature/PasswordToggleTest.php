<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class PasswordToggleTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_the_create_user_form_has_an_eye_button_for_each_password_field(): void
    {
        $this->actingAs($this->administrator())->get(route('users.create'))->assertOk()
            ->assertSee('js/mostrar-contrasena.js', false)
            ->assertSee('data-campo="password"', false)
            ->assertSee('data-campo="password_confirmation"', false)
            ->assertSee('aria-label="Mostrar contraseña"', false)
            ->assertSee('id="password" name="password" type="password"', false);
    }

    public function test_the_login_form_has_an_eye_button(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('js/mostrar-contrasena.js', false)
            ->assertSee('data-campo="password"', false)
            ->assertSee('type="password"', false);
    }

    public function test_the_eye_button_stays_hidden_until_the_script_runs(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('aria-pressed="false" hidden>', false);
    }

    public function test_the_script_file_exists(): void
    {
        $this->assertFileExists(public_path('js/mostrar-contrasena.js'));
    }
}
