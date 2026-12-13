<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApplicationShellTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Cada enlace de la barra lateral con el permiso que lo habilita.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function sidebarLinks(): array
    {
        return [
            'recibos' => ['receipts.view', 'receipts.index', 'Recibos'],
            'organización académica' => ['catalogs.manage', 'catalogs.home', 'Organización académica'],
            'conceptos de cobro' => ['fees.manage', 'charge-concepts.index', 'Conceptos de cobro'],
            'tarifas' => ['fees.manage', 'fees.index', 'Tarifas'],
            'usuarios' => ['users.view', 'users.index', 'Usuarios'],
        ];
    }

    private function userWith(array $permissions): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->givePermissionTo($permissions);
    }

    /**
     * El HTML de la barra lateral, sin el resto de la página.
     */
    private function sidebarOf(string $html): string
    {
        $this->assertSame(1, preg_match('#<aside class="lateral[^"]*".*?</aside>#s', $html, $matches), 'La página no tiene barra lateral.');

        return $matches[0];
    }

    #[DataProvider('sidebarLinks')]
    public function test_each_sidebar_link_is_shown_only_with_its_permission(string $permission, string $routeName, string $label): void
    {
        $withPermission = $this->userWith(['students.view', $permission]);
        $sidebar = $this->sidebarOf($this->actingAs($withPermission)->get(route('students.index'))->assertOk()->getContent());

        $this->assertStringContainsString('href="'.route($routeName).'"', $sidebar);
        $this->assertStringContainsString($label, $sidebar);

        $withoutPermission = User::factory()->create()->givePermissionTo('students.view');
        $sidebar = $this->sidebarOf($this->actingAs($withoutPermission)->get(route('students.index'))->assertOk()->getContent());

        $this->assertStringNotContainsString('href="'.route($routeName).'"', $sidebar);
    }

    public function test_dashboard_and_students_links_need_their_own_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->givePermissionTo(['students.view']);

        $sidebar = $this->sidebarOf($this->actingAs($user)->get(route('students.index'))->assertOk()->getContent());

        $this->assertStringNotContainsString('href="'.route('dashboard').'"', $sidebar);
        $this->assertStringContainsString('href="'.route('students.index').'"', $sidebar);

        $dashboardOnly = User::factory()->create()->givePermissionTo(['dashboard.view']);
        $sidebar = $this->sidebarOf($this->actingAs($dashboardOnly)->get(route('dashboard'))->assertOk()->getContent());

        $this->assertStringContainsString('href="'.route('dashboard').'"', $sidebar);
        $this->assertStringNotContainsString('href="'.route('students.index').'"', $sidebar);
    }

    public function test_active_link_is_marked_with_aria_current(): void
    {
        $user = $this->userWith(['dashboard.view', 'students.view']);

        $sidebar = $this->sidebarOf($this->actingAs($user)->get(route('students.index'))->assertOk()->getContent());
        $this->assertSame(1, substr_count($sidebar, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#class="lateral-enlace activo" href="'.preg_quote(route('students.index'), '#').'" aria-current="page"#', $sidebar);

        $sidebar = $this->sidebarOf($this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent());
        $this->assertSame(1, substr_count($sidebar, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#class="lateral-enlace activo" href="'.preg_quote(route('dashboard'), '#').'" aria-current="page"#', $sidebar);
    }

    public function test_user_block_shows_initials_name_role_and_logout_form(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create(['name' => 'Óscar Girón Pérez'])->assignRole('Administrador');

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('<details class="usuario">', false)
            ->assertSeeInOrder(['ÓG', 'Óscar Girón Pérez', 'Administrador'])
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('Cerrar sesión');
    }

    public function test_user_without_a_role_shows_a_placeholder_role(): void
    {
        $user = $this->userWith(['dashboard.view']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Sin rol');
    }

    public function test_dashboard_shows_the_welcome_message_and_the_summary_cards(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['name' => 'Ana Directora'])->assignRole('Administrador');
        AcademicYear::factory()->create();

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('Panel de tesorería')
            ->assertSee('Bienvenido, Ana Directora.')
            ->assertSee('Estudiantes matriculados')
            ->assertSee('Cobrado hoy')
            ->assertSee('Cobrado este mes')
            ->assertSee('Saldo pendiente');
    }

    public function test_dashboard_without_module_permissions_shows_the_no_modules_notice(): void
    {
        $user = $this->userWith(['dashboard.view']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('Tu usuario aún no tiene módulos asignados. Pide al administrador que te dé acceso.')
            ->assertDontSee('class="tarjeta-cifra', false);
    }

    public function test_login_form_keeps_its_fields_and_only_loads_the_password_eye_script(): void
    {
        $response = $this->get('/login')->assertOk()
            ->assertSee('name="email"', false)
            ->assertSee('autocomplete="username"', false)
            ->assertSee('name="password"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('placeholder="Correo electrónico"', false)
            ->assertSee('placeholder="Contraseña"', false)
            ->assertSee('IHER · Choluteca');

        $this->assertSame(1, substr_count($response->getContent(), '<script'));
        $this->assertStringContainsString('<script src="'.asset('js/mostrar-contrasena.js').'" defer></script>', $response->getContent());
    }

    public function test_login_form_keeps_the_typed_email_and_shows_errors_as_alerts(): void
    {
        $this->from('/login')->post('/login', ['email' => 'nadie@example.com', 'password' => 'mala']);

        $this->get('/login')->assertOk()
            ->assertSee('value="nadie@example.com"', false)
            ->assertSee('role="alert"', false)
            ->assertSee('Las credenciales proporcionadas no son válidas.');
    }
}
