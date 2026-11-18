<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

/**
 * Reporte 6 (especificación 07): el listado de recibos con filtros, totales,
 * datos de anulación y versión imprimible.
 */
class ReceiptReportTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function receipt(string $issuedAt, string $total = '100.00', bool $voided = false, array $attributes = []): Receipt
    {
        $factory = Receipt::factory();

        if ($voided) {
            $factory = $factory->voided();
        }

        return $factory->create(['issued_at' => $issuedAt, 'total' => $total] + $attributes);
    }

    /**
     * @return array<string, mixed>
     */
    private function totalsOf(TestResponse $response): array
    {
        return $response->viewData('totals');
    }

    public function test_the_date_filter_includes_the_first_and_last_second_of_each_day(): void
    {
        $this->receipt('2027-03-14 23:59:59');
        $this->receipt('2027-03-15 00:00:00', '10.00');
        $this->receipt('2027-03-15 23:59:59', '20.00');
        $this->receipt('2027-03-16 00:00:00');

        $response = $this->actingAs($this->administrator())
            ->get(route('receipts.index', ['from' => '2027-03-15', 'to' => '2027-03-15']))
            ->assertOk()->assertSessionHasNoErrors();

        $this->assertSame(2, $response->viewData('receipts')->total());
        $this->assertSame(['issuedCount' => 2, 'issuedTotal' => '30.00', 'voidedCount' => 0, 'voidedTotal' => '0.00', 'net' => '30.00'], $this->totalsOf($response));
    }

    public function test_a_single_date_is_an_open_range(): void
    {
        $this->receipt('2027-03-14 12:00:00');
        $this->receipt('2027-03-16 12:00:00');
        $admin = $this->administrator();

        $this->assertSame(1, $this->actingAs($admin)->get(route('receipts.index', ['from' => '2027-03-15']))->viewData('receipts')->total());
        $this->assertSame(1, $this->actingAs($admin)->get(route('receipts.index', ['to' => '2027-03-15']))->viewData('receipts')->total());
    }

    public function test_the_status_filter_and_the_totals_by_status(): void
    {
        $this->receipt('2027-03-15 09:00:00', '100.00');
        $this->receipt('2027-03-15 09:10:00', '50.50');
        $this->receipt('2027-03-15 09:20:00', '30.00', voided: true);
        $admin = $this->administrator();

        $all = $this->actingAs($admin)->get(route('receipts.index'))->assertOk();
        $this->assertSame(['issuedCount' => 2, 'issuedTotal' => '150.50', 'voidedCount' => 1, 'voidedTotal' => '30.00', 'net' => '150.50'], $this->totalsOf($all));
        $all->assertSee('Ingreso neto')->assertSee('L 150.50');

        $issued = $this->actingAs($admin)->get(route('receipts.index', ['status' => 'Emitido']))->assertOk();
        $this->assertSame(2, $issued->viewData('receipts')->total());
        $this->assertSame(0, $this->totalsOf($issued)['voidedCount']);

        $voided = $this->actingAs($admin)->get(route('receipts.index', ['status' => 'Anulado']))->assertOk();
        $this->assertSame(1, $voided->viewData('receipts')->total());
        $this->assertSame(['issuedCount' => 0, 'issuedTotal' => '0.00', 'voidedCount' => 1, 'voidedTotal' => '30.00', 'net' => '0.00'], $this->totalsOf($voided));

        $this->assertSame(3, $this->actingAs($admin)->get(route('receipts.index', ['status' => '']))->viewData('receipts')->total());
    }

    public function test_the_totals_cover_every_filtered_receipt_not_only_the_current_page(): void
    {
        $student = Student::factory()->create();
        $cashier = User::factory()->create();

        foreach (range(1, 25) as $index) {
            $this->receipt('2027-03-15 09:00:00', '10.00', attributes: ['student_id' => $student->id, 'received_by' => $cashier->id]);
        }

        foreach (range(1, 3) as $index) {
            $this->receipt('2027-03-15 09:00:00', '5.00', voided: true, attributes: ['student_id' => $student->id, 'received_by' => $cashier->id]);
        }

        $admin = $this->administrator();

        foreach ([1, 2] as $page) {
            $response = $this->actingAs($admin)->get(route('receipts.index', ['page' => $page]))->assertOk();
            $this->assertSame(['issuedCount' => 25, 'issuedTotal' => '250.00', 'voidedCount' => 3, 'voidedTotal' => '15.00', 'net' => '250.00'], $this->totalsOf($response));
        }

        $this->assertCount(20, $this->actingAs($admin)->get(route('receipts.index'))->viewData('receipts')->items());
    }

    public function test_the_cashier_filter_needs_its_permission_and_is_otherwise_ignored(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Cajera']);
        $beto = User::factory()->create(['name' => 'Beto Cajero']);
        $this->receipt('2027-03-15 09:00:00', '100.00', attributes: ['received_by' => $ana->id]);
        $this->receipt('2027-03-15 09:05:00', '33.00', attributes: ['received_by' => $beto->id]);

        $withFilter = $this->userWith(['receipts.view', 'reports.filter-cashier']);
        $response = $this->actingAs($withFilter)->get(route('receipts.index', ['cashier' => $beto->id]))->assertOk()
            ->assertSee('name="cashier"', false)
            ->assertSee('Ana Cajera')
            ->assertSee('L 33.00');
        $this->assertSame(1, $response->viewData('receipts')->total());
        $this->assertSame('33.00', $this->totalsOf($response)['issuedTotal']);

        $without = $this->userWith(['receipts.view']);
        $response = $this->actingAs($without)->get(route('receipts.index', ['cashier' => $beto->id]))->assertOk()
            ->assertSessionHasNoErrors()
            ->assertDontSee('name="cashier"', false);
        $this->assertSame(2, $response->viewData('receipts')->total());
        $this->assertSame('133.00', $this->totalsOf($response)['issuedTotal']);

        $this->actingAs($without)->get(route('receipts.index', ['cashier' => 'abc']))->assertOk()->assertSessionHasNoErrors();
    }

    public function test_the_search_still_works_combined_with_the_filters(): void
    {
        $maria = Student::factory()->create(['first_names' => 'Maria', 'last_names' => 'Lopez Ayala', 'dni' => '0601199001234']);
        $pedro = Student::factory()->create(['first_names' => 'Pedro', 'last_names' => 'Ramos Diaz', 'dni' => '0601199005678']);
        $this->receipt('2027-03-10 09:00:00', '10.00', attributes: ['student_id' => $maria->id]);
        $this->receipt('2027-03-15 09:00:00', '20.00', attributes: ['student_id' => $maria->id]);
        $this->receipt('2027-03-15 09:00:00', '40.00', attributes: ['student_id' => $pedro->id]);
        $admin = $this->administrator();

        $response = $this->actingAs($admin)->get(route('receipts.index', ['search' => 'Lopez', 'from' => '2027-03-15']))->assertOk();
        $this->assertSame(1, $response->viewData('receipts')->total());
        $this->assertSame('20.00', $this->totalsOf($response)['issuedTotal']);

        $response = $this->actingAs($admin)->get(route('receipts.index', ['search' => '0601-1990-05678', 'status' => 'Emitido']))->assertOk();
        $this->assertSame(1, $response->viewData('receipts')->total());
        $this->assertSame('40.00', $this->totalsOf($response)['issuedTotal']);
    }

    public function test_voided_receipts_show_who_voided_them_when_and_why(): void
    {
        $voider = User::factory()->create(['name' => 'Rosa Anuladora']);
        $this->receipt('2027-03-15 09:00:00', '30.00', attributes: [
            'status' => 'Anulado',
            'voided_at' => '2027-03-15 09:45:00',
            'voided_by' => $voider->id,
            'voided_by_name' => 'Rosa Anuladora',
            'void_reason' => 'Cobro duplicado por error',
        ]);

        $this->actingAs($this->administrator())->get(route('receipts.index'))->assertOk()
            ->assertSee('Anulado por Rosa Anuladora el 15/03/2027 09:45')
            ->assertSee('Cobro duplicado por error');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'fecha inicial inválida' => [['from' => '2027-02-30'], 'from'],
            'fecha inicial con texto' => [['from' => 'ayer'], 'from'],
            'fecha final como arreglo' => [['to' => ['2027-03-01']], 'to'],
            'fecha final con formato distinto' => [['to' => '15/03/2027'], 'to'],
            'rango invertido' => [['from' => '2027-03-10', 'to' => '2027-03-01'], 'to'],
            'rango de más de 366 días' => [['from' => '2026-01-01', 'to' => '2027-01-02'], 'to'],
            'estado inexistente' => [['status' => 'Pendiente'], 'status'],
            'estado como arreglo' => [['status' => ['Emitido']], 'status'],
            'cajero inexistente' => [['cashier' => '999999'], 'cashier'],
            'cajero con texto' => [['cashier' => 'abc'], 'cashier'],
            'búsqueda demasiado larga' => [['search' => 'a'], 'search'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_give_validation_errors_and_never_a_server_error(array $query, string $field): void
    {
        $user = $this->userWith(['receipts.view', 'reports.export', 'reports.filter-cashier']);

        if ($field === 'search') {
            $query = ['search' => str_repeat('a', 101)];
        }

        $this->actingAs($user)->get(route('receipts.index', $query))->assertRedirect(route('receipts.index'))->assertSessionHasErrors($field);
        $this->actingAs($user)->get(route('receipts.report', $query))->assertRedirect(route('receipts.index'))->assertSessionHasErrors($field);
        $this->actingAs($user)->followingRedirects()->get(route('receipts.index', $query))->assertOk();
    }

    public function test_a_range_of_exactly_366_days_is_accepted(): void
    {
        $this->actingAs($this->administrator())
            ->get(route('receipts.index', ['from' => '2026-01-01', 'to' => '2027-01-01']))
            ->assertOk()->assertSessionHasNoErrors();
    }

    public function test_the_print_version_needs_both_permissions_and_the_button_follows_export(): void
    {
        $this->receipt('2027-03-15 09:00:00', '123.45');

        $this->get(route('receipts.report'))->assertRedirect('/login');
        $this->actingAs($this->userWith(['receipts.view']))->get(route('receipts.report'))->assertForbidden()->assertDontSee('123.45');
        $this->actingAs($this->userWith(['reports.export']))->get(route('receipts.report'))->assertForbidden();
        $this->actingAs($this->userWith(['receipts.view', 'reports.export']))->get(route('receipts.report'))->assertOk();

        $this->actingAs($this->userWith(['receipts.view']))->get(route('receipts.index'))->assertOk()
            ->assertDontSee('Imprimir / Guardar PDF')
            ->assertDontSee(route('receipts.report'), false);

        $this->actingAs($this->userWith(['receipts.view', 'reports.export']))->get(route('receipts.index', ['status' => 'Emitido', 'page' => 1]))->assertOk()
            ->assertSee('Imprimir / Guardar PDF')
            ->assertSee(route('receipts.report', ['status' => 'Emitido']), false);
    }

    public function test_the_print_version_has_letterhead_filters_totals_voiding_data_and_no_scripts(): void
    {
        $this->receipt('2027-03-15 09:00:00', '500.00');
        $this->receipt('2027-03-15 09:10:00', '70.00', attributes: [
            'status' => 'Anulado',
            'voided_at' => '2027-03-15 09:45:00',
            'voided_by' => User::factory()->create()->id,
            'voided_by_name' => 'Rosa Anuladora',
            'void_reason' => 'Error de digitación',
        ]);
        $this->receipt('2027-02-01 09:00:00', '9999.00');
        $user = $this->userWith(['receipts.view', 'reports.export']);
        $user->forceFill(['name' => 'Marta Impresora'])->save();

        $response = $this->actingAs($user)->get(route('receipts.report', ['from' => '2027-03-01', 'to' => '2027-03-31']))->assertOk()
            ->assertSee('Instituto Hondureño de Educación por Radio')
            ->assertSee('Sede Choluteca')
            ->assertSee('img/logo-iher.webp', false)
            ->assertSee('Recibos emitidos y anulados')
            ->assertSee('01/03/2027')
            ->assertSee('31/03/2027')
            ->assertSee('Ingreso neto: L 500.00')
            ->assertSee('Rosa Anuladora')
            ->assertSee('Error de digitación')
            ->assertDontSee('9,999.00')
            ->assertSee('Generado el 15/03/2027 10:00 por Marta Impresora')
            ->assertDontSee('lateral-enlace', false);

        $this->assertStringNotContainsString('<script', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $response->getContent());
    }

    public function test_the_print_version_lists_at_most_2000_receipts_with_a_notice_and_full_totals(): void
    {
        $student = Student::factory()->create();
        $cashier = User::factory()->create();
        $start = (int) DB::table('receipts')->max('number');
        $rows = [];

        foreach (range(1, 2001) as $index) {
            $rows[] = [
                'number' => $start + $index,
                'student_id' => $student->id,
                'student_name' => 'Estudiante de prueba',
                'student_dni' => null,
                'issued_at' => '2027-03-15 09:00:00',
                'total' => '10.00',
                'payment_method' => 'Efectivo',
                'received_by' => $cashier->id,
                'received_by_name' => $cashier->name,
                'status' => 'Emitido',
                'submission_token' => (string) Str::uuid(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('receipts')->insert($chunk);
        }

        $response = $this->actingAs($this->administrator())->get(route('receipts.report'))->assertOk()
            ->assertSee('Hay más de 2,000 recibos')
            ->assertSee('Ingreso neto: L 20,010.00');

        $this->assertSame(2000, $response->viewData('receipts')->count());
        $this->assertTrue($response->viewData('truncated'));
        $this->assertSame(2001, $this->totalsOf($response)['issuedCount']);

    }

    public function test_the_print_version_without_receipts_shows_the_empty_state_and_no_notice(): void
    {
        $this->actingAs($this->administrator())->get(route('receipts.report'))->assertOk()
            ->assertSee('No se encontraron recibos.')
            ->assertDontSee('Hay más de');
    }

    public function test_the_sidebar_keeps_receipts_active_and_the_reports_card_links_to_the_list(): void
    {
        $admin = $this->administrator();
        $html = $this->actingAs($admin)->get(route('receipts.index'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'lateral-enlace activo'));
        $this->assertStringContainsString('lateral-enlace activo" href="'.route('receipts.index').'"', $html);
        $this->assertStringNotContainsString('<script', $html);

        $this->actingAs($admin)->get(route('reports.index'))->assertOk()
            ->assertSee('Recibos emitidos y anulados')
            ->assertSee('href="'.route('receipts.index').'"', false);
    }
}
