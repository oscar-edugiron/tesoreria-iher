<?php

namespace Tests\Feature;

use App\Models\Receipt;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class ReceiptSearchNormalizationTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_a_dni_written_with_hyphens_or_spaces_finds_the_receipt(): void
    {
        $admin = $this->administrator();
        Receipt::factory()->create(['student_name' => 'Con Dni Buscado', 'student_dni' => '0601199001234']);
        Receipt::factory()->create(['student_name' => 'Otro Estudiante', 'student_dni' => '0801200055555']);

        foreach (['0601-1990-01234', '0601 1990 01234', ' 0601-1990 01234 ', '0601199001234'] as $term) {
            $this->actingAs($admin)->get(route('receipts.index', ['search' => $term]))->assertOk()
                ->assertSee('Con Dni Buscado')
                ->assertDontSee('Otro Estudiante');
        }
    }

    public function test_a_receipt_number_with_spaces_or_hyphens_is_still_an_exact_number_search(): void
    {
        $admin = $this->administrator();
        Receipt::factory()->create(['number' => 15, 'student_dni' => null, 'student_name' => 'Recibo Quince']);
        Receipt::factory()->create(['number' => 150, 'student_dni' => null, 'student_name' => 'Recibo Ciento Cincuenta']);

        $this->actingAs($admin)->get(route('receipts.index', ['search' => '0-15']))->assertOk()
            ->assertSee('Recibo Quince')
            ->assertDontSee('Recibo Ciento Cincuenta');
    }

    public function test_a_term_with_only_hyphens_falls_back_to_the_name_search_without_error(): void
    {
        $admin = $this->administrator();
        Receipt::factory()->create(['student_dni' => null, 'student_name' => 'María-José Pérez']);
        Receipt::factory()->create(['student_dni' => null, 'student_name' => 'Sin Guion']);

        $this->actingAs($admin)->get(route('receipts.index', ['search' => '-']))->assertOk()
            ->assertSee('María-José Pérez')
            ->assertDontSee('Sin Guion');
    }
}
