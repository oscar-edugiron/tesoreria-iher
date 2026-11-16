<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class ReceiptTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $receipt = Receipt::factory()->create();

        $this->get('/receipts')->assertRedirect('/login');
        $this->get("/receipts/{$receipt->id}")->assertRedirect('/login');
    }

    public function test_director_and_cashier_get_forbidden(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $receipt = Receipt::factory()->create();

        foreach (['Directora', 'Cajero'] as $role) {
            $user = User::factory()->create()->assignRole($role);

            $this->actingAs($user)->get(route('receipts.index'))->assertForbidden();
            $this->actingAs($user)->get(route('receipts.show', $receipt))->assertForbidden();
        }
    }

    public function test_user_without_receipts_view_is_forbidden_even_with_other_permissions(): void
    {
        $user = $this->userWith(['payments.create', 'receipts.void', 'charges.view']);
        $receipt = Receipt::factory()->create();

        $this->actingAs($user)->get(route('receipts.index'))->assertForbidden();
        $this->actingAs($user)->get(route('receipts.show', $receipt))->assertForbidden();
    }

    public function test_inactive_account_is_sent_to_login(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->get(route('receipts.show', $receipt))->assertRedirect('/login');
    }

    public function test_nonexistent_receipt_gives_404(): void
    {
        $this->actingAs($this->administrator())->get('/receipts/999')->assertNotFound();
    }

    public function test_receipt_page_shows_all_the_copied_data(): void
    {
        $admin = $this->administrator();
        $collector = User::factory()->create(['name' => 'Carla Cajera']);
        $student = Student::factory()->create(['first_names' => 'Actual', 'last_names' => 'Cambiado', 'dni' => '0000000000000']);
        $a = Charge::factory()->other()->create(['student_id' => $student->id, 'description' => 'Descripción actual A', 'amount' => '1500.00']);
        $b = Charge::factory()->other()->create(['student_id' => $student->id, 'description' => 'Descripción actual B', 'amount' => '250.50']);
        $receipt = Receipt::factory()->paying([[$a, '1250.00'], [$b, '250.50']])->create([
            'number' => 15,
            'student_id' => $student->id,
            'student_name' => 'María Elena López Pineda',
            'student_dni' => '0601199001234',
            'issued_at' => '2026-11-15 14:35:00',
            'payment_method' => 'Depósito bancario',
            'payment_reference' => 'BAC-998877',
            'received_by' => $collector->id,
        ]);
        DB::table('payments')->where('id', $receipt->payments()->orderBy('id')->value('id'))->update(['description' => 'Mensualidad de marzo 2027 (copia)']);
        DB::table('payments')->where('id', $receipt->payments()->orderByDesc('id')->value('id'))->update(['description' => 'Libros (copia)']);

        $this->actingAs($admin)->get(route('receipts.show', $receipt))->assertOk()
            ->assertSee('Recibo n.º 000015 | Tesorería IHER')
            ->assertSee(asset('img/logo-iher.webp'), false)
            ->assertSee('Instituto Hondureño de Educación por Radio — Choluteca')
            ->assertSee('Recibo n.º 000015')
            ->assertSee('15/11/2026 14:35')
            ->assertSee('María Elena López Pineda')
            ->assertSee('0601-1990-01234')
            ->assertSee('Mensualidad de marzo 2027 (copia)')
            ->assertSee('Libros (copia)')
            ->assertSee('L 1,250.00')
            ->assertSee('L 250.50')
            ->assertSee('L 1,500.50')
            ->assertSee('Depósito bancario')
            ->assertSee('BAC-998877')
            ->assertSee('Recibido por: Carla Cajera')
            ->assertSee('Use Ctrl + P para imprimir')
            ->assertSee('no-imprimir', false)
            ->assertDontSee('Actual')
            ->assertDontSee('Cambiado')
            ->assertDontSee('Descripción actual')
            ->assertDontSee('ANULADO');
    }

    public function test_receipt_number_is_padded_to_six_digits_and_wider_numbers_are_kept(): void
    {
        $admin = $this->administrator();
        $small = Receipt::factory()->create(['number' => 1]);
        $big = Receipt::factory()->create(['number' => 1234567]);

        $this->actingAs($admin)->get(route('receipts.show', $small))->assertSee('Recibo n.º 000001');
        $this->actingAs($admin)->get(route('receipts.show', $big))->assertSee('Recibo n.º 1234567');
    }

    public function test_receipt_without_dni_or_reference(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create(['student_dni' => null, 'payment_reference' => null]);

        $this->actingAs($admin)->get(route('receipts.show', $receipt))->assertOk()
            ->assertSee('Sin DNI')
            ->assertDontSee('Referencia:');
    }

    public function test_html_in_copied_data_is_escaped(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create(['student_name' => '<b>Hack</b>', 'payment_reference' => '<script>x</script>']);

        $this->actingAs($admin)->get(route('receipts.show', $receipt))->assertOk()
            ->assertDontSee('<b>Hack</b>', false)
            ->assertDontSee('<script>x</script>', false)
            ->assertSee('&lt;b&gt;Hack&lt;/b&gt;', false);
    }

    public function test_voided_receipt_shows_the_voiding_stamp(): void
    {
        $admin = $this->administrator();
        $voider = User::factory()->create(['name' => 'Ana Anuladora']);
        $receipt = Receipt::factory()->voided()->create([
            'voided_at' => '2026-11-16 09:05:00', 'voided_by' => $voider->id, 'void_reason' => 'Monto equivocado',
        ]);

        $this->actingAs($admin)->get(route('receipts.show', $receipt))->assertOk()
            ->assertSee('ANULADO')
            ->assertSee('16/11/2026 09:05')
            ->assertSee('Ana Anuladora')
            ->assertSee('Monto equivocado')
            ->assertDontSee(route('receipts.void.form', $receipt), false);
    }

    public function test_void_link_appears_only_with_the_permission_and_for_issued_receipts(): void
    {
        $receipt = Receipt::factory()->create();
        $voided = Receipt::factory()->voided()->create();

        $viewer = $this->userWith(['receipts.view']);
        $this->actingAs($viewer)->get(route('receipts.show', $receipt))->assertOk()
            ->assertDontSee('Anular recibo')
            ->assertDontSee(route('receipts.void.form', $receipt), false);

        $admin = $this->administrator();
        $this->actingAs($admin)->get(route('receipts.show', $receipt))->assertOk()
            ->assertSee('Anular recibo')
            ->assertSee(route('receipts.void.form', $receipt), false);
        $this->actingAs($admin)->get(route('receipts.show', $voided))->assertOk()
            ->assertDontSee('Anular recibo');
    }

    public function test_receipt_page_has_no_edit_actions_and_print_styles_exist(): void
    {
        $admin = $this->administrator();
        $receipt = Receipt::factory()->create();

        $this->actingAs($admin)->get(route('receipts.show', $receipt))->assertOk()
            ->assertDontSee('Editar')
            ->assertDontSee('name="_method"', false)
            ->assertDontSee('name="void_reason"', false);
        $css = file_get_contents(public_path('css/administracion.css'));
        $this->assertStringContainsString('@media print', $css);
        $this->assertStringContainsString('.no-imprimir', $css);
    }

    public function test_index_lists_the_most_recent_first_with_their_data(): void
    {
        $admin = $this->administrator();
        Receipt::factory()->create(['number' => 1, 'student_name' => 'Antigua Alumna', 'issued_at' => '2026-01-10 08:00:00', 'total' => '10.00']);
        Receipt::factory()->create(['number' => 3, 'student_name' => 'Reciente Alumno', 'issued_at' => '2026-03-10 08:00:00', 'total' => '3000.00', 'payment_method' => 'Transferencia']);
        Receipt::factory()->voided()->create(['number' => 2, 'student_name' => 'Media Alumna', 'issued_at' => '2026-02-10 08:00:00', 'total' => '20.00']);

        $response = $this->actingAs($admin)->get(route('receipts.index'))->assertOk()
            ->assertSee('Recibos | Tesorería IHER')
            ->assertSeeInOrder(['Reciente Alumno', 'Media Alumna', 'Antigua Alumna'])
            ->assertSee('000003')
            ->assertSee('10/03/2026 08:00')
            ->assertSee('L 3,000.00')
            ->assertSee('Transferencia')
            ->assertSee('Anulado')
            ->assertSee('Emitido')
            ->assertSee('Ver');

        $this->assertSame(3, substr_count($response->getContent(), 'aria-label="Ver"'));
        $this->actingAs($admin)->get(route('receipts.index'))->assertSee(route('receipts.show', Receipt::where('number', 3)->firstOrFail()), false);
    }

    public function test_index_is_paginated_by_20_and_keeps_the_search(): void
    {
        $admin = $this->administrator();

        foreach (range(1, 25) as $n) {
            Receipt::factory()->create(['number' => $n, 'student_name' => 'Juan Pérez '.$n, 'issued_at' => now()->subDays(100 - $n)]);
        }

        Receipt::factory()->create(['number' => 26, 'student_name' => 'Otra Persona', 'issued_at' => now()]);

        $first = $this->actingAs($admin)->get(route('receipts.index'))->assertOk();
        $this->assertSame(20, substr_count($first->getContent(), 'aria-label="Ver"'));
        $first->assertSee('Página 1 de 2')->assertSee('Siguiente')->assertDontSee('Anterior');

        $second = $this->actingAs($admin)->get(route('receipts.index', ['page' => 2]))->assertOk();
        $this->assertSame(6, substr_count($second->getContent(), 'aria-label="Ver"'));
        $second->assertSee('Anterior');

        $search = $this->actingAs($admin)->get(route('receipts.index', ['search' => 'Juan']))->assertOk()
            ->assertSee('Página 1 de 2')
            ->assertDontSee('Otra Persona');
        $this->assertSame(20, substr_count($search->getContent(), 'aria-label="Ver"'));
        $search->assertSee('search=Juan', false);
    }

    public function test_search_by_exact_receipt_number_or_dni_containing_the_digits(): void
    {
        $admin = $this->administrator();
        Receipt::factory()->create(['number' => 15, 'student_name' => 'Alumna Quince', 'student_dni' => '0601199001234']);
        Receipt::factory()->create(['number' => 150, 'student_name' => 'Alumna Ciento Cincuenta', 'student_dni' => null]);
        Receipt::factory()->create(['number' => 7, 'student_name' => 'Alumno Siete', 'student_dni' => '0801200055150']);
        Receipt::factory()->create(['number' => 8, 'student_name' => 'Alumno Ocho', 'student_dni' => '0501200011111']);

        $this->actingAs($admin)->get(route('receipts.index', ['search' => '15']))->assertOk()
            ->assertSee('Alumna Quince')
            ->assertSee('Alumno Siete')
            ->assertDontSee('Alumna Ciento Cincuenta')
            ->assertDontSee('Alumno Ocho');

        $this->actingAs($admin)->get(route('receipts.index', ['search' => '0601199001234']))->assertOk()
            ->assertSee('Alumna Quince')
            ->assertDontSee('Alumno Siete');

        $this->actingAs($admin)->get(route('receipts.index', ['search' => '99999999999999999999999999']))->assertOk()
            ->assertSee('No se encontraron recibos.');
    }

    public function test_search_by_name_with_escaped_wildcards(): void
    {
        $admin = $this->administrator();
        Receipt::factory()->create(['student_name' => 'María López']);
        Receipt::factory()->create(['student_name' => 'Pedro 100% Real']);
        Receipt::factory()->create(['student_name' => 'Ana_B Gómez']);
        Receipt::factory()->create(['student_name' => 'AnaXB Gómez']);

        $this->actingAs($admin)->get(route('receipts.index', ['search' => 'lópez']))->assertOk()
            ->assertSee('María López')->assertDontSee('Pedro');
        $this->actingAs($admin)->get(route('receipts.index', ['search' => '%']))->assertOk()
            ->assertSee('Pedro 100% Real')->assertDontSee('María López');
        $this->actingAs($admin)->get(route('receipts.index', ['search' => 'Ana_B']))->assertOk()
            ->assertSee('Ana_B Gómez')->assertDontSee('AnaXB Gómez');
        $this->actingAs($admin)->get(route('receipts.index', ['search' => 'zzz']))->assertOk()
            ->assertSee('No se encontraron recibos.');
    }

    public function test_search_validation(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('receipts.index', ['search' => str_repeat('a', 101)]))->assertSessionHasErrors('search');
        $this->actingAs($admin)->get(route('receipts.index', ['search' => ['x']]))->assertSessionHasErrors('search');
    }

    public function test_receipts_section_of_the_account_appears_only_with_the_permission(): void
    {
        $student = Student::factory()->create();
        $charge = Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '100.00']);
        $receipt = Receipt::factory()->paying([[$charge, '100.00']])->create(['number' => 12, 'issued_at' => '2026-11-15 14:35:00', 'payment_method' => 'Efectivo']);
        Receipt::factory()->create();

        $viewer = $this->userWith(['charges.view']);
        $this->actingAs($viewer)->get(route('students.account', $student))->assertOk()
            ->assertDontSee('Recibos')
            ->assertDontSee(route('receipts.show', $receipt), false);

        $admin = $this->administrator();
        $response = $this->actingAs($admin)->get(route('students.account', $student))->assertOk()
            ->assertSee('Recibos')
            ->assertSee('000012')
            ->assertSee('15/11/2026 14:35')
            ->assertSee('L 100.00')
            ->assertSee('Emitido')
            ->assertSee(route('receipts.show', $receipt), false);
        $this->assertSame(1, substr_count($response->getContent(), 'href="'.route('receipts.show', $receipt).'"'));
    }
}
