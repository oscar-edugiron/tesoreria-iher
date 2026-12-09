<?php

namespace Tests\Feature;

use App\Enums\ReceiptStatus;
use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Subsede;
use App\Models\SubsedeContribution;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class SubsedeContributionTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Subsede $subsede, AcademicYear $year, array $overrides = []): array
    {
        return $overrides + [
            'subsede_id' => $subsede->id,
            'academic_year_id' => $year->id,
            'concept' => 'Matrícula',
            'students_count' => 20,
            'amount' => '5000.00',
            'delivered_by' => 'Tesorero de El Triunfo',
            'notes' => 'Primera entrega',
            'submission_token' => (string) Str::uuid(),
        ];
    }

    public function test_registering_a_contribution_issues_the_next_sub_number(): void
    {
        $admin = $this->administrator();
        $subsede = Subsede::factory()->create(['name' => 'El Triunfo']);
        $year = AcademicYear::factory()->create();

        $response = $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year));

        $contribution = SubsedeContribution::firstOrFail();
        $response->assertRedirect(route('subsede-contributions.show', $contribution));
        $this->assertSame('SUB-000001', $contribution->formatted_number);
        $this->assertSame('El Triunfo', $contribution->subsede_name);
        $this->assertSame($admin->name, $contribution->received_by_name);
        $this->assertSame('5000.00', $contribution->amount);
        $this->assertSame(20, $contribution->students_count);
        $this->assertSame('Tesorero de El Triunfo', $contribution->delivered_by);
        $this->assertSame('Primera entrega', $contribution->notes);
        $this->assertNull($contribution->months);
        $this->assertSame(ReceiptStatus::Issued, $contribution->status);
    }

    public function test_a_double_submit_does_not_create_two_contributions(): void
    {
        $admin = $this->administrator();
        $payload = $this->payload(Subsede::factory()->create(), AcademicYear::factory()->create());

        $this->actingAs($admin)->post(route('subsede-contributions.store'), $payload);
        $this->actingAs($admin)->post(route('subsede-contributions.store'), $payload)
            ->assertRedirect(route('subsede-contributions.show', SubsedeContribution::firstOrFail()));

        $this->assertSame(1, SubsedeContribution::count());
        $this->assertSame(1, (int) DB::table('subsede_contribution_counters')->value('last_number'));
    }

    public function test_the_monthly_contribution_requires_months_and_stores_them_normalized(): void
    {
        $admin = $this->administrator();
        $subsede = Subsede::factory()->create();
        $year = AcademicYear::factory()->create();
        $monthly = ['concept' => 'Aporte de mensualidad'];

        $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year, $monthly))->assertSessionHasErrors('months');
        $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year, $monthly + ['months' => []]))->assertSessionHasErrors('months');
        $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year, $monthly + ['months' => [1]]))->assertSessionHasErrors('months.0');
        $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year, $monthly + ['months' => [12]]))->assertSessionHasErrors('months.0');
        $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year, $monthly + ['months' => ['x']]))->assertSessionHasErrors('months.0');
        $this->assertSame(0, SubsedeContribution::count());

        $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year, $monthly + ['months' => [5, 2, 5]]))->assertSessionHasNoErrors();
        $this->assertSame('2,5', SubsedeContribution::firstOrFail()->months);
    }

    public function test_other_concepts_reject_months(): void
    {
        $admin = $this->administrator();
        $subsede = Subsede::factory()->create();
        $year = AcademicYear::factory()->create();

        foreach (['Matrícula', 'Libros'] as $concept) {
            $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year, ['concept' => $concept, 'months' => [2]]))->assertSessionHasErrors('months');
        }

        $this->assertSame(0, SubsedeContribution::count());

        $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($subsede, $year, ['concept' => 'Libros']))->assertSessionHasNoErrors();
        $this->assertNull(SubsedeContribution::firstOrFail()->months);
    }

    public function test_an_inactive_subsede_is_not_offered_and_is_rejected(): void
    {
        $admin = $this->administrator();
        Subsede::factory()->create(['name' => 'Activa Uno']);
        $inactive = Subsede::factory()->inactive()->create(['name' => 'Inactiva Dos']);
        $year = AcademicYear::factory()->create();

        $this->actingAs($admin)->get(route('subsede-contributions.create'))->assertOk()->assertSee('Activa Uno')->assertDontSee('Inactiva Dos');
        $this->actingAs($admin)->post(route('subsede-contributions.store'), $this->payload($inactive, $year))->assertSessionHasErrors('subsede_id');
        $this->assertSame(0, SubsedeContribution::count());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidFields(): array
    {
        return [
            'sin subsede' => [['subsede_id' => ''], 'subsede_id'],
            'subsede inexistente' => [['subsede_id' => 999999], 'subsede_id'],
            'sin año' => [['academic_year_id' => ''], 'academic_year_id'],
            'año inexistente' => [['academic_year_id' => 999999], 'academic_year_id'],
            'concepto inválido' => [['concept' => 'Otro'], 'concept'],
            'sin concepto' => [['concept' => ''], 'concept'],
            'cantidad cero' => [['students_count' => 0], 'students_count'],
            'cantidad enorme' => [['students_count' => 100001], 'students_count'],
            'cantidad decimal' => [['students_count' => '2.5'], 'students_count'],
            'cantidad vacía' => [['students_count' => ''], 'students_count'],
            'monto cero' => [['amount' => '0'], 'amount'],
            'monto negativo' => [['amount' => '-5'], 'amount'],
            'monto tres decimales' => [['amount' => '10.123'], 'amount'],
            'monto texto' => [['amount' => 'abc'], 'amount'],
            'monto científico' => [['amount' => '1e3'], 'amount'],
            'monto excesivo' => [['amount' => '100000000.00'], 'amount'],
            'sin monto' => [['amount' => ''], 'amount'],
            'sin quien entrega' => [['delivered_by' => ''], 'delivered_by'],
            'quien entrega largo' => [['delivered_by' => str_repeat('x', 151)], 'delivered_by'],
            'observaciones largas' => [['notes' => str_repeat('x', 256)], 'notes'],
            'token inválido' => [['submission_token' => 'no-es-uuid'], 'submission_token'],
            'sin token' => [['submission_token' => ''], 'submission_token'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_data_is_rejected(array $override, string $field): void
    {
        $admin = $this->administrator();
        $payload = $this->payload(Subsede::factory()->create(), AcademicYear::factory()->create(), $override);

        $this->actingAs($admin)->post(route('subsede-contributions.store'), $payload)->assertSessionHasErrors($field);
        $this->assertSame(0, SubsedeContribution::count());
    }

    public function test_the_maximum_amount_and_count_are_accepted_and_notes_are_optional(): void
    {
        $admin = $this->administrator();
        $payload = $this->payload(Subsede::factory()->create(), AcademicYear::factory()->create(), ['amount' => '99999999.99', 'students_count' => 100000, 'notes' => '']);

        $this->actingAs($admin)->post(route('subsede-contributions.store'), $payload)->assertSessionHasNoErrors();

        $contribution = SubsedeContribution::firstOrFail();
        $this->assertSame('99999999.99', $contribution->amount);
        $this->assertNull($contribution->notes);
    }

    public function test_the_create_form_shows_the_month_checkboxes_and_a_token_without_scripts(): void
    {
        $admin = $this->administrator();
        Subsede::factory()->create();
        AcademicYear::factory()->create();

        $response = $this->actingAs($admin)->get(route('subsede-contributions.create'))->assertOk();

        $response->assertSee('febrero')->assertSee('noviembre')
            ->assertSee('name="submission_token"', false)->assertDontSee('<script', false);
        $this->assertSame(10, substr_count($response->getContent(), 'name="months[]"'));
    }

    public function test_the_show_page_is_a_printable_voucher(): void
    {
        $admin = $this->administrator();
        $contribution = SubsedeContribution::factory()->monthly([3, 4])->create([
            'subsede_name' => 'El Triunfo', 'students_count' => 17, 'amount' => '4250.50', 'delivered_by' => 'Doña Rosa', 'received_by_name' => 'Cajera Uno', 'notes' => 'Sin novedad',
        ]);

        $this->actingAs($admin)->get(route('subsede-contributions.show', $contribution))
            ->assertOk()
            ->assertSee('Instituto Hondureño de Educación por Radio')
            ->assertSee($contribution->formatted_number)
            ->assertSee('El Triunfo')
            ->assertSee('Aporte de mensualidad')
            ->assertSee('marzo, abril')
            ->assertSee('17')
            ->assertSee('L 4,250.50')
            ->assertSee('Doña Rosa')
            ->assertSee('Cajera Uno')
            ->assertSee('Sin novedad')
            ->assertSee('Entregado por')
            ->assertSee('Recibido por')
            ->assertSee('Anular entrega')
            ->assertDontSee('ANULADO')
            ->assertDontSee('<script', false);
    }

    public function test_a_voided_voucher_shows_the_seal_and_no_void_button(): void
    {
        $admin = $this->administrator();
        $contribution = SubsedeContribution::factory()->voided()->create(['void_reason' => 'Monto mal digitado', 'voided_by_name' => 'Admin Test']);

        $this->actingAs($admin)->get(route('subsede-contributions.show', $contribution))
            ->assertOk()->assertSee('ANULADO')->assertSee('Monto mal digitado')->assertSee('Admin Test')->assertDontSee('Anular entrega');
        $this->actingAs($admin)->get(route('subsede-contributions.void.form', $contribution))
            ->assertRedirect(route('subsede-contributions.show', $contribution))->assertSessionHasErrors('contribution');
    }

    public function test_voiding_requires_a_reason_and_records_the_author(): void
    {
        $admin = $this->administrator();
        $contribution = SubsedeContribution::factory()->create();

        $this->actingAs($admin)->get(route('subsede-contributions.void.form', $contribution))->assertOk()->assertSee('name="void_reason"', false);
        $this->actingAs($admin)->patch(route('subsede-contributions.void', $contribution), ['void_reason' => '  '])->assertSessionHasErrors('void_reason');
        $this->actingAs($admin)->patch(route('subsede-contributions.void', $contribution), ['void_reason' => str_repeat('x', 256)])->assertSessionHasErrors('void_reason');
        $this->assertFalse($contribution->fresh()->isVoided());

        $this->actingAs($admin)->patch(route('subsede-contributions.void', $contribution), ['void_reason' => ' Duplicada '])
            ->assertRedirect(route('subsede-contributions.show', $contribution))->assertSessionHas('status');

        $voided = $contribution->fresh();
        $this->assertTrue($voided->isVoided());
        $this->assertSame('Duplicada', $voided->void_reason);
        $this->assertSame($admin->id, $voided->voided_by);
        $this->assertSame($admin->name, $voided->voided_by_name);
        $this->assertNotNull($voided->voided_at);

        $this->actingAs($admin)->patch(route('subsede-contributions.void', $contribution), ['void_reason' => 'Otra vez'])->assertSessionHasErrors('contribution');
        $this->assertSame('Duplicada', $contribution->fresh()->void_reason);
    }

    public function test_the_list_filters_and_totals_cover_everything_filtered(): void
    {
        $admin = $this->administrator();
        $triunfo = Subsede::factory()->create(['name' => 'El Triunfo']);
        $pespire = Subsede::factory()->create(['name' => 'Pespire']);
        $year = AcademicYear::factory()->create();
        $otherYear = AcademicYear::factory()->create();

        SubsedeContribution::factory()->for($triunfo)->create(['subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id, 'amount' => '100.00', 'received_at' => '2027-03-10 10:00:00']);
        SubsedeContribution::factory()->for($triunfo)->create(['subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id, 'amount' => '50.25', 'received_at' => '2027-03-11 10:00:00']);
        SubsedeContribution::factory()->for($triunfo)->voided()->create(['subsede_name' => 'El Triunfo', 'academic_year_id' => $year->id, 'amount' => '70.00', 'received_at' => '2027-03-11 11:00:00']);
        SubsedeContribution::factory()->for($pespire)->books()->create(['subsede_name' => 'Pespire', 'academic_year_id' => $otherYear->id, 'amount' => '999.00', 'received_at' => '2027-04-01 10:00:00']);

        $view = $this->actingAs($admin)->get(route('subsede-contributions.index'))->assertOk();
        $this->assertSame(['count' => 3, 'total' => '1149.25', 'voidedCount' => 1, 'voidedTotal' => '70.00'], $this->totals($view->viewData('totals')));

        $filtered = $this->actingAs($admin)->get(route('subsede-contributions.index', ['subsede_id' => $triunfo->id, 'academic_year_id' => $year->id]))->assertOk();
        $this->assertSame(['count' => 2, 'total' => '150.25', 'voidedCount' => 1, 'voidedTotal' => '70.00'], $this->totals($filtered->viewData('totals')));

        $byStatus = $this->actingAs($admin)->get(route('subsede-contributions.index', ['status' => 'Anulado']));
        $this->assertSame(['count' => 0, 'total' => '0.00', 'voidedCount' => 1, 'voidedTotal' => '70.00'], $this->totals($byStatus->viewData('totals')));

        $byConcept = $this->actingAs($admin)->get(route('subsede-contributions.index', ['concept' => 'Libros']));
        $this->assertSame(1, $byConcept->viewData('totals')['issuedCount']);

        $byDate = $this->actingAs($admin)->get(route('subsede-contributions.index', ['from' => '2027-03-11', 'to' => '2027-03-11']));
        $this->assertSame(['count' => 1, 'total' => '50.25', 'voidedCount' => 1, 'voidedTotal' => '70.00'], $this->totals($byDate->viewData('totals')));

        $this->actingAs($admin)->get(route('subsede-contributions.index', ['from' => '2027-03-12', 'to' => '2027-03-11']))->assertRedirect(route('subsede-contributions.index'))->assertSessionHasErrors('to');
        $this->actingAs($admin)->get(route('subsede-contributions.index', ['concept' => 'Nada']))->assertSessionHasErrors('concept');
        $this->actingAs($admin)->get(route('subsede-contributions.index', ['subsede_id' => 999999]))->assertSessionHasErrors('subsede_id');
    }

    /**
     * @param  array{issuedCount: int, issuedTotal: string, voidedCount: int, voidedTotal: string}  $totals
     * @return array{count: int, total: string, voidedCount: int, voidedTotal: string}
     */
    private function totals(array $totals): array
    {
        return ['count' => $totals['issuedCount'], 'total' => $totals['issuedTotal'], 'voidedCount' => $totals['voidedCount'], 'voidedTotal' => $totals['voidedTotal']];
    }

    public function test_the_list_is_paginated_by_fifty_with_totals_over_all_pages(): void
    {
        $admin = $this->administrator();
        SubsedeContribution::factory()->count(55)->sequence(fn ($sequence): array => ['number' => $sequence->index + 1])->create(['amount' => '10.00']);

        $response = $this->actingAs($admin)->get(route('subsede-contributions.index'))->assertOk();

        $this->assertSame(50, $response->viewData('contributions')->count());
        $this->assertSame(55, $response->viewData('contributions')->total());
        $this->assertSame('550.00', $response->viewData('totals')['issuedTotal']);
        $this->actingAs($admin)->get(route('subsede-contributions.index', ['page' => 2]))->assertOk();
    }

    public function test_the_list_shows_voided_details_and_has_no_scripts(): void
    {
        $admin = $this->administrator();
        SubsedeContribution::factory()->voided()->create(['subsede_name' => 'La Unión', 'void_reason' => 'Error de digitación']);

        $this->actingAs($admin)->get(route('subsede-contributions.index'))->assertOk()
            ->assertSee('La Unión')->assertSee('Error de digitación')->assertSee('Registrar entrega')->assertDontSee('<script', false);
    }

    public function test_every_route_is_forbidden_without_its_permission(): void
    {
        $contribution = SubsedeContribution::factory()->create();
        $subsede = Subsede::factory()->create();
        $year = AcademicYear::factory()->create();
        $nobody = $this->userWith(['dashboard.view', 'receipts.view', 'receipts.void', 'payments.create']);

        $this->actingAs($nobody)->get(route('subsede-contributions.index'))->assertForbidden();
        $this->actingAs($nobody)->get(route('subsede-contributions.create'))->assertForbidden();
        $this->actingAs($nobody)->post(route('subsede-contributions.store'), $this->payload($subsede, $year))->assertForbidden();
        $this->actingAs($nobody)->get(route('subsede-contributions.show', $contribution))->assertForbidden();
        $this->actingAs($nobody)->get(route('subsede-contributions.void.form', $contribution))->assertForbidden();
        $this->actingAs($nobody)->patch(route('subsede-contributions.void', $contribution), ['void_reason' => 'x'])->assertForbidden();
        $this->actingAs($nobody)->get(route('reports.subsedes'))->assertForbidden();
        $this->actingAs($nobody)->get(route('reports.subsedes.print'))->assertForbidden();

        $viewer = $this->userWith(['subsede-contributions.view']);
        $this->actingAs($viewer)->get(route('subsede-contributions.index'))->assertOk();
        $this->actingAs($viewer)->get(route('subsede-contributions.show', $contribution))->assertOk();
        $this->actingAs($viewer)->get(route('subsede-contributions.create'))->assertForbidden();
        $this->actingAs($viewer)->post(route('subsede-contributions.store'), $this->payload($subsede, $year))->assertForbidden();
        $this->actingAs($viewer)->get(route('subsede-contributions.void.form', $contribution))->assertForbidden();
        $this->actingAs($viewer)->patch(route('subsede-contributions.void', $contribution), ['void_reason' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->get(route('reports.subsedes'))->assertOk();
        $this->actingAs($viewer)->get(route('reports.subsedes.print'))->assertForbidden();
        $this->assertSame(1, SubsedeContribution::count());
        $this->assertFalse($contribution->fresh()->isVoided());

        $creator = $this->userWith(['subsede-contributions.create']);
        $this->actingAs($creator)->get(route('subsede-contributions.create'))->assertOk();
        $this->actingAs($creator)->get(route('subsede-contributions.index'))->assertForbidden();

        $this->actingAs($this->userWith(['subsede-contributions.void']))->get(route('subsede-contributions.void.form', $contribution))->assertOk();

        $printer = $this->userWith(['subsede-contributions.view', 'reports.export']);
        $this->actingAs($printer)->get(route('reports.subsedes.print'))->assertOk();
    }

    public function test_guests_and_unknown_or_malformed_ids(): void
    {
        $contribution = SubsedeContribution::factory()->create();

        $this->get(route('subsede-contributions.index'))->assertRedirect('/login');
        $this->get(route('subsede-contributions.show', $contribution))->assertRedirect('/login');

        $admin = $this->administrator();
        $this->actingAs($admin)->get('/subsedes/entregas/999999')->assertNotFound();
        $this->actingAs($admin)->get('/subsedes/entregas/1abc')->assertNotFound();
    }

    public function test_it_changes_nothing_of_students_charges_payments_or_receipts(): void
    {
        $admin = $this->administrator();
        $payload = $this->payload(Subsede::factory()->create(), AcademicYear::factory()->create());

        $this->actingAs($admin)->post(route('subsede-contributions.store'), $payload);
        $this->actingAs($admin)->patch(route('subsede-contributions.void', SubsedeContribution::firstOrFail()), ['void_reason' => 'Prueba']);

        $this->assertSame(0, Charge::count() + Payment::count() + Receipt::count());
        $this->assertSame(0, (int) DB::table('receipt_counters')->value('last_number'));
    }

    public function test_internal_pages_have_exactly_one_active_menu_link(): void
    {
        $admin = $this->administrator();
        $contribution = SubsedeContribution::factory()->create();
        $subsede = Subsede::factory()->create();
        $pages = [
            route('subsedes.home'),
            route('subsedes.index'),
            route('subsedes.create'),
            route('subsedes.edit', $subsede),
            route('subsede-contributions.index'),
            route('subsede-contributions.create'),
            route('subsede-contributions.show', $contribution),
            route('subsede-contributions.void.form', $contribution),
        ];

        foreach ($pages as $url) {
            $content = $this->actingAs($admin)->get($url)->assertOk()->assertDontSee('<script', false)->getContent();

            $this->assertSame(1, substr_count($content, 'class="lateral-enlace activo"'), $url);
            $this->assertMatchesRegularExpression('#class="lateral-enlace activo" href="'.preg_quote(route('subsedes.home'), '#').'" aria-current="page"#', $content, $url);
        }

        foreach ([route('dashboard'), route('receipts.index'), route('reports.index'), route('reports.subsedes')] as $url) {
            $content = $this->actingAs($admin)->get($url)->assertOk()->assertSee('href="'.route('subsedes.home').'"', false)->getContent();
            $this->assertSame(1, substr_count($content, 'class="lateral-enlace activo"'), $url);
        }
    }
}
