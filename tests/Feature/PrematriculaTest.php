<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Enrollment;
use App\Models\EnrollmentProposal;
use App\Models\Grade;
use App\Models\Shift;
use App\Models\User;
use App\Services\AcademicYearClosing;
use App\Services\EnrollmentTransition;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

/**
 * Especificación 09, ajuste del 8 de diciembre de 2026: prematrícula por
 * grado, carrera en la fila, confirmar todo y crear el año siguiente.
 */
class PrematriculaTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private AcademicYear $source;

    private AcademicYear $target;

    private Grade $tenth;

    private Grade $eleventh;

    private Grade $twelfth;

    private Career $bch;

    private Career $btp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = AcademicYear::factory()->create(['year' => 2050]);
        $this->target = AcademicYear::factory()->create(['year' => 2051]);
        $this->twelfth = Grade::factory()->requiringCareer()->create(['name' => 'Doceavo', 'sort_order' => 12, 'is_final' => true]);
        $this->eleventh = Grade::factory()->requiringCareer()->create(['name' => 'Undécimo', 'sort_order' => 11, 'next_grade_id' => $this->twelfth->id]);
        $this->tenth = Grade::factory()->create(['name' => 'Décimo', 'sort_order' => 10, 'next_grade_id' => $this->eleventh->id]);
        $this->bch = Career::factory()->offeredIn([$this->eleventh], $this->eleventh)->create(['name' => 'BCH']);
        $this->btp = Career::factory()->offeredIn([$this->twelfth], $this->twelfth)->create(['name' => 'BTP']);
    }

    private function base(?AcademicYear $year = null): string
    {
        return '/cierre-de-ano/'.($year ?? $this->source)->id;
    }

    /**
     * Propuesta pendiente desde una matrícula del grado de origen.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function proposal(Grade $from, ?Grade $to = null, array $attributes = [], ?AcademicYear $year = null): EnrollmentProposal
    {
        $source = Enrollment::factory()->create(['academic_year_id' => ($year ?? $this->source)->id, 'grade_id' => $from->id, 'enrolled_on' => '2050-01-10']);
        DB::table('enrollments')->where('id', $source->id)->update(['academic_result' => 'Aprobado', 'result_recorded_at' => now(), 'result_recorded_by' => User::factory()->create()->id]);

        return EnrollmentProposal::factory()->create($attributes + [
            'manually_set' => true,
            'source_enrollment_id' => $source->id,
            'target_academic_year_id' => $this->target->id,
            'grade_id' => ($to ?? $from)->id,
        ]);
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function batch(array $ids, array $extra = []): array
    {
        return ['proposals' => $ids, 'enrolled_on' => now()->toDateString()] + $extra;
    }

    // --- Criterio 15: marcadas por omisión -------------------------------------------------

    public function test_pending_rows_come_checked_with_a_grade_and_the_batch_only_confirms_the_checked_ones(): void
    {
        $admin = $this->administrator();
        $kept = $this->proposal($this->tenth);
        $left = $this->proposal($this->tenth);
        $discarded = $this->proposal($this->tenth, null, ['status' => ProposalStatus::Discarded]);

        $html = $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->tenth->id)->assertOk()
            ->assertSee('Confirmar matrícula de los marcados')->getContent();
        $this->assertMatchesRegularExpression('/name="proposals\[\]" value="'.$kept->id.'"[^>]*\schecked/', $html);
        $this->assertMatchesRegularExpression('/name="proposals\[\]" value="'.$left->id.'"[^>]*\schecked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="proposals\[\]" value="'.$discarded->id.'"/', $html);

        $this->assertStringContainsString('name="return_grade" value="'.$this->tenth->id.'"', $html);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$kept->id]) + ['return_grade' => (string) $this->tenth->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect($this->base().'/propuestas?grade_id='.$this->tenth->id);

        $this->assertSame(ProposalStatus::Confirmed, $kept->fresh()->status);
        $this->assertSame(ProposalStatus::Proposed, $left->fresh()->status);
        $this->assertSame(ProposalStatus::Discarded, $discarded->fresh()->status);
    }

    public function test_without_a_grade_the_list_shows_a_summary_per_source_grade(): void
    {
        $admin = $this->administrator();
        $pending = $this->proposal($this->tenth);
        $this->proposal($this->tenth, null, ['status' => ProposalStatus::Confirmed, 'confirmed_at' => now(), 'confirmed_by' => $admin->id]);
        $this->proposal($this->tenth, null, ['status' => ProposalStatus::Discarded]);
        Enrollment::factory()->create(['academic_year_id' => $this->source->id, 'grade_id' => $this->tenth->id]);

        $html = $this->actingAs($admin)->get($this->base().'/propuestas')->assertOk()
            ->assertSee('Décimo')
            ->assertSee('grade_id='.$this->tenth->id, false)
            ->assertSee('Confirmar todo el año')
            ->getContent();

        $this->assertStringNotContainsString('name="proposals[]"', $html);
        $this->assertStringNotContainsString($pending->student->last_names, $html);
        $this->assertStringContainsString('Revisar', $html);
    }

    public function test_status_and_decision_filters_still_list_rows_without_a_grade(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposal($this->tenth);
        $this->proposal($this->tenth, null, ['status' => ProposalStatus::Discarded]);

        $html = $this->actingAs($admin)->get($this->base().'/propuestas?status=Propuesta')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'name="proposals[]"'));
        $this->assertStringContainsString('name="proposals[]" value="'.$proposal->id.'"', $html);
    }

    public function test_the_screen_texts_use_the_prematricula_names(): void
    {
        $admin = $this->administrator();
        $this->proposal($this->tenth);

        $html = $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->tenth->id)->assertOk()
            ->assertSee('Prematrícula')->assertSee('Prematriculado')->assertSee('No continúa')->assertSee('Generar prematrícula')
            ->getContent();
        $this->assertStringNotContainsString('Descartar', $html);
        $this->assertStringNotContainsString('Preparar propuestas', $html);
    }

    // --- Criterio 16: carrera en la fila ------------------------------------------------------

    public function test_a_row_that_needs_a_career_shows_only_the_careers_offered_in_its_grade(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposal($this->tenth, $this->eleventh);
        $withCareer = $this->proposal($this->tenth, $this->eleventh, ['career_id' => $this->bch->id]);
        $noCareerGrade = $this->proposal($this->tenth);

        $html = $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->tenth->id)->assertOk()->getContent();

        $this->assertStringContainsString('name="careers['.$proposal->id.']"', $html);
        $this->assertStringNotContainsString('name="careers['.$withCareer->id.']"', $html);
        $this->assertStringNotContainsString('name="careers['.$noCareerGrade->id.']"', $html);
        $this->assertStringContainsString('>BCH</option>', $html);
        $this->assertStringNotContainsString('>BTP</option>', $html);
    }

    public function test_choosing_the_career_in_the_row_and_confirming_creates_the_enrollment_with_it(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposal($this->tenth, $this->eleventh);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => $this->bch->id]]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 1 && $result['failed'] === []);

        $proposal->refresh();
        $this->assertSame($this->bch->id, $proposal->career_id);
        $this->assertTrue($proposal->manually_set);
        $this->assertSame($this->bch->id, Enrollment::query()->where('academic_year_id', $this->target->id)->sole()->career_id);
    }

    public function test_a_career_not_offered_in_the_grade_is_reported_without_affecting_the_rest(): void
    {
        $admin = $this->administrator();
        $bad = $this->proposal($this->tenth, $this->eleventh);
        $good = $this->proposal($this->tenth, $this->eleventh);
        $plain = $this->proposal($this->tenth);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$bad->id, $good->id, $plain->id], ['careers' => [$bad->id => $this->btp->id, $good->id => $this->bch->id]]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 2
                && count($result['failed']) === 1
                && $result['failed'][0]['proposal'] === $bad->id
                && str_contains($result['failed'][0]['reason'], 'BTP'));

        $this->assertSame(ProposalStatus::Proposed, $bad->fresh()->status);
        $this->assertNull($bad->fresh()->career_id);
        $this->assertSame(ProposalStatus::Confirmed, $good->fresh()->status);
        $this->assertSame(ProposalStatus::Confirmed, $plain->fresh()->status);
    }

    public function test_a_checked_row_that_needs_a_career_and_has_none_fails_with_the_reason(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposal($this->tenth, $this->eleventh);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => '']]))
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 0 && $result['failed'][0]['reason'] === 'Falta elegir la carrera.');
    }

    public function test_the_careers_field_is_validated(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposal($this->tenth, $this->eleventh);
        $foreign = $this->proposal($this->tenth, $this->eleventh, [], AcademicYear::factory()->create(['year' => 2049]));

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => 'x']))->assertSessionHasErrors('careers');
        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => ['abc' => $this->bch->id]]))->assertSessionHasErrors();
        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => 'abc']]))->assertSessionHasErrors();
        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$foreign->id => $this->bch->id]]))->assertSessionHasErrors('careers');

        $this->assertNull($foreign->fresh()->career_id);
        $this->assertSame(ProposalStatus::Proposed, $proposal->fresh()->status);
    }

    // --- Criterio 17: confirmar todo -----------------------------------------------------------

    public function test_confirm_all_for_a_grade_only_confirms_the_pending_ones_of_that_grade_and_year(): void
    {
        $admin = $this->administrator();
        $inGrade = $this->proposal($this->tenth);
        $inGradeToo = $this->proposal($this->tenth);
        $discarded = $this->proposal($this->tenth, null, ['status' => ProposalStatus::Discarded]);
        $otherGrade = $this->proposal($this->eleventh);
        $otherYear = $this->proposal($this->tenth, null, [], AcademicYear::factory()->create(['year' => 2049]));
        $chargesBefore = DB::table('charges')->count();

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar-todo', ['confirm' => '1', 'grade_id' => $this->tenth->id, 'enrolled_on' => now()->toDateString()])
            ->assertRedirect($this->base().'/propuestas?grade_id='.$this->tenth->id)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 2);

        $this->assertSame(ProposalStatus::Confirmed, $inGrade->fresh()->status);
        $this->assertSame(ProposalStatus::Confirmed, $inGradeToo->fresh()->status);
        $this->assertSame(ProposalStatus::Discarded, $discarded->fresh()->status);
        $this->assertSame(ProposalStatus::Proposed, $otherGrade->fresh()->status);
        $this->assertSame(ProposalStatus::Proposed, $otherYear->fresh()->status);
        $this->assertSame($chargesBefore, DB::table('charges')->count());
    }

    public function test_confirm_all_without_a_grade_covers_the_whole_year_and_reports_failures(): void
    {
        $admin = $this->administrator();
        $one = $this->proposal($this->tenth);
        $two = $this->proposal($this->eleventh, null, ['career_id' => $this->bch->id]);
        $failing = $this->proposal($this->tenth, $this->eleventh);
        $otherYear = $this->proposal($this->tenth, null, [], AcademicYear::factory()->create(['year' => 2049]));

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar-todo', ['confirm' => '1', 'enrolled_on' => now()->toDateString()])
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 2 && count($result['failed']) === 1 && $result['failed'][0]['proposal'] === $failing->id);

        $this->assertSame(ProposalStatus::Confirmed, $one->fresh()->status);
        $this->assertSame(ProposalStatus::Confirmed, $two->fresh()->status);
        $this->assertSame(ProposalStatus::Proposed, $failing->fresh()->status);
        $this->assertSame(ProposalStatus::Proposed, $otherYear->fresh()->status);
    }

    public function test_confirm_all_requires_the_checkbox_and_valid_data(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposal($this->tenth);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar-todo', ['enrolled_on' => now()->toDateString()])->assertSessionHasErrors('confirm');
        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar-todo', ['confirm' => '1', 'grade_id' => 'abc'])->assertSessionHasErrors('grade_id');
        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar-todo', ['confirm' => '1', 'enrolled_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('enrolled_on');

        $this->assertSame(ProposalStatus::Proposed, $proposal->fresh()->status);
    }

    public function test_the_confirm_all_panel_appears_in_the_grade_view(): void
    {
        $this->proposal($this->tenth);

        $this->actingAs($this->administrator())->get($this->base().'/propuestas?grade_id='.$this->tenth->id)->assertOk()
            ->assertSee($this->base().'/propuestas/confirmar-todo', false)
            ->assertSee('name="confirm"', false);
    }

    // --- Criterio 18: crear el año siguiente -------------------------------------------------------

    public function test_creating_the_next_year_creates_only_year_plus_one_and_is_idempotent(): void
    {
        $admin = $this->administrator();
        $latest = AcademicYear::factory()->create(['year' => 2060]);

        $this->actingAs($admin)->post($this->base($latest).'/crear-siguiente')
            ->assertRedirect(route('year-closing.index'))
            ->assertSessionHas('status');

        $created = AcademicYear::query()->where('year', 2061)->sole();
        $this->assertTrue($created->is_active);
        $this->assertSame(0, AcademicYear::query()->where('year', 2062)->count());

        $this->actingAs($admin)->post($this->base($latest).'/crear-siguiente')->assertRedirect(route('year-closing.index'))->assertSessionHas('status');
        $this->assertSame(1, AcademicYear::query()->where('year', 2061)->count());

        $this->actingAs($admin)->post($this->base().'/crear-siguiente')->assertSessionHas('status');
        $this->assertSame(1, AcademicYear::query()->where('year', 2051)->count());
    }

    public function test_the_index_offers_create_year_only_when_missing_and_allowed(): void
    {
        $admin = $this->administrator();
        $lonely = AcademicYear::factory()->create(['year' => 2070]);
        Enrollment::factory()->create(['academic_year_id' => $lonely->id, 'grade_id' => $this->tenth->id, 'enrolled_on' => '2070-01-10']);
        $withoutCatalogs = $this->userWith(['academic-results.manage', 'enrollment-transition.prepare']);

        $this->actingAs($admin)->get('/cierre-de-ano')->assertOk()
            ->assertSee($this->base($lonely).'/crear-siguiente', false)
            ->assertSee('Crear año 2071')
            ->assertDontSee($this->base().'/crear-siguiente', false);
        $this->actingAs($withoutCatalogs)->get('/cierre-de-ano')->assertOk()->assertDontSee('/crear-siguiente', false);
    }

    public function test_the_compact_card_of_a_year_without_enrollments_does_not_offer_creating_the_next_year(): void
    {
        $empty = AcademicYear::factory()->create(['year' => 2080]);

        $this->actingAs($this->administrator())->get('/cierre-de-ano')->assertOk()
            ->assertSee('Sin matrículas todavía.')
            ->assertDontSee($this->base($empty).'/crear-siguiente', false);
    }

    public function test_the_next_year_is_not_created_beyond_2100(): void
    {
        $last = AcademicYear::factory()->create(['year' => 2100]);

        $this->actingAs($this->administrator())->post($this->base($last).'/crear-siguiente')
            ->assertRedirect(route('year-closing.index'))
            ->assertSessionHasErrors(['year' => 'El año no puede ser posterior a 2100.']);

        $this->assertSame(0, AcademicYear::query()->where('year', 2101)->count());
    }

    public function test_the_index_prepares_directly_toward_the_next_year(): void
    {
        $html = $this->actingAs($this->administrator())->get('/cierre-de-ano')->assertOk()
            ->assertSee('Generar prematrícula 2051')
            ->assertSee($this->base().'/preparar', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/name="target_academic_year_id"\s+value="'.$this->target->id.'"/', $html);

        $this->proposal($this->tenth);
        $before = EnrollmentProposal::query()->count();
        $this->actingAs($this->administrator())->post($this->base().'/preparar', ['target_academic_year_id' => $this->target->id])->assertRedirect($this->base().'/propuestas');
        $this->assertSame($before, EnrollmentProposal::query()->count());
    }

    // --- Propuestas automáticas (manually_set = false) -----------------------------------------

    /**
     * Propuesta automática Décimo (Aprobado) -> Undécimo sin carrera.
     */
    private function automaticToEleventh(): EnrollmentProposal
    {
        return $this->proposal($this->tenth, $this->eleventh, ['manually_set' => false]);
    }

    public function test_a_chosen_career_does_not_bypass_the_stale_source_check_and_is_not_saved(): void
    {
        $admin = $this->administrator();
        $failedSince = $this->automaticToEleventh();
        $withdrawnSince = $this->automaticToEleventh();
        DB::table('enrollments')->where('id', $failedSince->source_enrollment_id)->update(['academic_result' => 'Reprobado']);
        DB::table('enrollments')->where('id', $withdrawnSince->source_enrollment_id)->update(['status' => 'Retirado', 'withdrawn_on' => '2050-03-01', 'academic_result' => null]);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$failedSince->id, $withdrawnSince->id], ['careers' => [$failedSince->id => $this->bch->id, $withdrawnSince->id => $this->bch->id]]))
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 0 && count($result['failed']) === 2);

        foreach ([$failedSince, $withdrawnSince] as $proposal) {
            $proposal->refresh();
            $this->assertSame(ProposalStatus::Proposed, $proposal->status);
            $this->assertNull($proposal->career_id);
            $this->assertFalse($proposal->manually_set);
        }

        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
    }

    public function test_a_chosen_career_is_applied_and_confirmed_in_a_valid_automatic_proposal(): void
    {
        $admin = $this->administrator();
        $proposal = $this->automaticToEleventh();

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => $this->bch->id]]))
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 1 && $result['failed'] === []);

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Confirmed, $proposal->status);
        $this->assertSame($this->bch->id, $proposal->career_id);
        $this->assertTrue($proposal->manually_set);
        $this->assertSame($admin->id, $proposal->updated_by);
        $this->assertSame($this->bch->id, Enrollment::query()->where('academic_year_id', $this->target->id)->sole()->career_id);
    }

    public function test_a_failed_confirmation_leaves_the_chosen_career_unsaved(): void
    {
        $proposal = $this->automaticToEleventh();
        $inactiveShift = Shift::factory()->inactive()->create();
        $proposal->forceFill(['shift_id' => $inactiveShift->id])->save();

        $this->actingAs($this->administrator())->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => $this->bch->id]]))
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 0 && count($result['failed']) === 1);

        $proposal->refresh();
        $this->assertNull($proposal->career_id);
        $this->assertFalse($proposal->manually_set);
        $this->assertSame(ProposalStatus::Proposed, $proposal->status);
    }

    public function test_only_the_confirm_permission_cannot_change_a_valid_career(): void
    {
        $confirmer = $this->userWith(['enrollment-transition.confirm']);
        $other = Career::factory()->offeredIn([$this->eleventh], $this->eleventh)->create(['name' => 'Otra']);
        $proposal = $this->proposal($this->tenth, $this->eleventh, ['manually_set' => false, 'career_id' => $this->bch->id]);

        $this->actingAs($confirmer)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => $other->id]]))
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 1);

        $this->assertSame($this->bch->id, $proposal->fresh()->career_id);
        $this->assertSame($this->bch->id, Enrollment::query()->where('academic_year_id', $this->target->id)->sole()->career_id);
    }

    public function test_a_career_no_longer_offered_in_the_grade_can_be_replaced_from_the_row(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposal($this->tenth, $this->eleventh, ['manually_set' => false, 'career_id' => $this->btp->id]);

        $html = $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->tenth->id)->assertOk()->getContent();
        $this->assertStringContainsString('name="careers['.$proposal->id.']"', $html);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => $this->bch->id]]))
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 1);

        $this->assertSame($this->bch->id, $proposal->fresh()->career_id);
    }

    public function test_an_inactive_career_fails_the_row(): void
    {
        $inactive = Career::factory()->inactive()->offeredIn([$this->eleventh], $this->eleventh)->create(['name' => 'Inactiva']);
        $proposal = $this->automaticToEleventh();

        $this->actingAs($this->administrator())->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => $inactive->id]]))
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 0 && $result['failed'][0]['reason'] === 'La carrera elegida no es válida.');

        $this->assertNull($proposal->fresh()->career_id);
        $this->assertSame(ProposalStatus::Proposed, $proposal->fresh()->status);
    }

    public function test_a_proposal_discarded_after_rendering_is_not_touched_by_a_submitted_career(): void
    {
        $proposal = $this->automaticToEleventh();
        $proposal->forceFill(['status' => ProposalStatus::Discarded])->save();

        $this->actingAs($this->administrator())->post($this->base().'/propuestas/confirmar', $this->batch([$proposal->id], ['careers' => [$proposal->id => $this->bch->id]]))
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['skipped'] === 1 && $result['created'] === 0);

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Discarded, $proposal->status);
        $this->assertNull($proposal->career_id);
        $this->assertFalse($proposal->manually_set);
    }

    public function test_validation_errors_keep_the_checked_rows_and_chosen_careers(): void
    {
        $admin = $this->administrator();
        $kept = $this->proposal($this->tenth, $this->eleventh);
        $left = $this->proposal($this->tenth, $this->eleventh);
        $list = $this->base().'/propuestas?grade_id='.$this->tenth->id;

        $this->actingAs($admin)->from($list)->post($this->base().'/propuestas/confirmar', [
            'proposals' => [$kept->id],
            'careers' => [$kept->id => $this->bch->id],
            'enrolled_on' => now()->addDay()->toDateString(),
        ])->assertRedirect($list)->assertSessionHasErrors('enrolled_on');

        $html = $this->actingAs($admin)->get($list)->getContent();
        $this->assertMatchesRegularExpression('/name="proposals\[\]" value="'.$kept->id.'"[^>]*\schecked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="proposals\[\]" value="'.$left->id.'"[^>]*\schecked/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$this->bch->id.'"\s+selected>BCH<\/option>/', $html);
    }

    // --- Resumen por grado ----------------------------------------------------------------------

    public function test_the_grade_summary_only_counts_eligible_enrollments_without_proposal(): void
    {
        $eligible = $this->resultEnrollment($this->tenth, 'Aprobado');
        $this->resultEnrollment($this->tenth, 'Reprobado');
        $this->resultEnrollment($this->twelfth, 'Aprobado');
        $this->resultEnrollment($this->tenth, null);
        $withdrawn = Enrollment::factory()->withdrawn()->create(['academic_year_id' => $this->source->id, 'grade_id' => $this->tenth->id]);
        $alreadyNext = $this->resultEnrollment($this->tenth, 'Aprobado');
        Enrollment::factory()->create(['academic_year_id' => $this->target->id, 'student_id' => $alreadyNext->student_id, 'grade_id' => $this->eleventh->id, 'enrolled_on' => '2051-01-10']);
        $withProposal = $this->resultEnrollment($this->tenth, 'Aprobado');
        EnrollmentProposal::factory()->create(['source_enrollment_id' => $withProposal->id, 'target_academic_year_id' => $this->target->id, 'grade_id' => $this->eleventh->id]);

        $rows = collect(app(EnrollmentTransition::class)->gradeSummary($this->source))->keyBy(fn (array $row): int => $row['grade']->id);

        $this->assertSame(2, $rows[$this->tenth->id]['without_proposal']);
        $this->assertSame(1, $rows[$this->tenth->id]['pending']);
        $this->assertSame(0, $rows[$this->twelfth->id]['without_proposal'] ?? 0);
        $this->assertNotNull($eligible);
        $this->assertNotNull($withdrawn);

        $step = collect(app(AcademicYearClosing::class)->stepsFor($this->source))->firstWhere('number', 2);
        $this->assertSame($step['total'] - $step['done'], $rows->sum('without_proposal'));
    }

    private function resultEnrollment(Grade $grade, ?string $result): Enrollment
    {
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $this->source->id, 'grade_id' => $grade->id, 'enrolled_on' => '2050-01-10']);

        if ($result !== null) {
            DB::table('enrollments')->where('id', $enrollment->id)->update(['academic_result' => $result, 'result_recorded_at' => now(), 'result_recorded_by' => User::factory()->create()->id]);
        }

        return $enrollment;
    }

    // --- Permisos --------------------------------------------------------------------------------

    public function test_the_new_routes_answer_403_without_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $proposal = $this->proposal($this->tenth);
        $payload = ['confirm' => '1', 'enrolled_on' => now()->toDateString()];
        $users = [
            User::factory()->create()->assignRole('Directora'),
            User::factory()->create()->assignRole('Cajero'),
            $this->userWith(['enrollment-transition.prepare', 'academic-results.manage']),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->post($this->base().'/propuestas/confirmar-todo', $payload)->assertForbidden();
        }

        foreach (array_slice($users, 0, 2) as $user) {
            $this->actingAs($user)->post($this->base().'/crear-siguiente')->assertForbidden();
        }

        $this->actingAs($this->userWith(['academic-results.manage', 'enrollment-transition.confirm']))->post($this->base().'/crear-siguiente')->assertForbidden();
        $this->assertSame(ProposalStatus::Proposed, $proposal->fresh()->status);
    }
}
