<?php

namespace Tests\Feature;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProposalDecision;
use App\Enums\ProposalStatus;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\EnrollmentProposal;
use App\Models\Fee;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Student;
use App\Models\User;
use App\Services\EnrollmentChargeGenerator;
use App\Services\EnrollmentTransition;
use App\Services\PaymentRegistrar;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

/**
 * Etapa 2 de la especificación 09: propuestas de matrícula, confirmación y
 * cierre de resultados del año.
 */
class EnrollmentTransitionTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private AcademicYear $source;

    private AcademicYear $target;

    /** @var array<string, Grade> */
    private array $grades;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = AcademicYear::factory()->create(['year' => 2034]);
        $this->target = AcademicYear::factory()->create(['year' => 2035]);

        // Primero avanza a Tercero (no al siguiente por orden), Tercero es el último y Sexto no tiene regla.
        $third = Grade::factory()->create(['name' => 'Tercero A', 'sort_order' => 3, 'is_final' => true]);
        $first = Grade::factory()->create(['name' => 'Primero A', 'sort_order' => 1, 'next_grade_id' => $third->id]);
        $second = Grade::factory()->create(['name' => 'Segundo A', 'sort_order' => 2]);
        $sixth = Grade::factory()->create(['name' => 'Sexto A', 'sort_order' => 6]);
        $this->grades = ['first' => $first, 'second' => $second, 'third' => $third, 'sixth' => $sixth];
    }

    private function enroll(Grade $grade, ?string $result = null, array $attributes = [], ?AcademicYear $year = null): Enrollment
    {
        $enrollment = Enrollment::factory()->create(array_merge([
            'academic_year_id' => ($year ?? $this->source)->id,
            'grade_id' => $grade->id,
            'enrolled_on' => '2026-01-10',
        ], $attributes));

        if ($result !== null) {
            DB::table('enrollments')->where('id', $enrollment->id)->update([
                'academic_result' => $result,
                'result_recorded_at' => now(),
                'result_recorded_by' => User::factory()->create()->id,
            ]);
        }

        return $enrollment->fresh();
    }

    private function base(): string
    {
        return "/cierre-de-ano/{$this->source->id}";
    }

    private function prepareAs(User $user): void
    {
        $this->actingAs($user)->post($this->base().'/preparar', ['target_academic_year_id' => $this->target->id])->assertSessionHasNoErrors();
    }

    private function proposalFor(Enrollment $enrollment): ?EnrollmentProposal
    {
        return EnrollmentProposal::query()->where('source_enrollment_id', $enrollment->id)->first();
    }

    private function closeYear(AcademicYear $year): void
    {
        DB::table('academic_years')->where('id', $year->id)->update([
            'results_closed_at' => now(),
            'results_closed_by' => User::factory()->create()->id,
        ]);
    }

    // --- Preparar -----------------------------------------------------------------------

    public function test_an_approved_enrollment_gets_a_proposal_to_the_configured_next_grade(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enroll($this->grades['first'], 'Aprobado');

        $this->prepareAs($admin);

        $proposal = $this->proposalFor($enrollment);
        $this->assertNotNull($proposal);
        $this->assertSame($this->grades['third']->id, $proposal->grade_id);
        $this->assertSame(ProposalDecision::Enroll, $proposal->decision);
        $this->assertSame(ProposalStatus::Proposed, $proposal->status);
        $this->assertSame($this->target->id, $proposal->target_academic_year_id);
        $this->assertSame($enrollment->student_id, $proposal->student_id);
        $this->assertSame($admin->id, $proposal->created_by);
    }

    public function test_a_graduate_gets_no_proposal(): void
    {
        $enrollment = $this->enroll($this->grades['third'], 'Aprobado');

        $this->prepareAs($this->administrator());

        $this->assertNull($this->proposalFor($enrollment));
    }

    public function test_a_failed_enrollment_gets_a_proposal_to_the_same_grade(): void
    {
        $enrollment = $this->enroll($this->grades['first'], 'Reprobado');
        $inFinal = $this->enroll($this->grades['third'], 'Reprobado');
        $withoutRule = $this->enroll($this->grades['sixth'], 'Reprobado');

        $this->prepareAs($this->administrator());

        $this->assertSame($this->grades['first']->id, $this->proposalFor($enrollment)->grade_id);
        $this->assertSame($this->grades['third']->id, $this->proposalFor($inFinal)->grade_id);
        $this->assertSame($this->grades['sixth']->id, $this->proposalFor($withoutRule)->grade_id);
    }

    public function test_withdrawn_pending_and_no_rule_enrollments_get_no_proposal(): void
    {
        $withdrawn = Enrollment::factory()->withdrawn()->create(['academic_year_id' => $this->source->id, 'grade_id' => $this->grades['first']->id]);
        $pending = $this->enroll($this->grades['first']);
        $noRule = $this->enroll($this->grades['sixth'], 'Aprobado');

        $this->prepareAs($this->administrator());

        $this->assertSame(0, EnrollmentProposal::query()->count());
        $this->assertNull($this->proposalFor($withdrawn));
        $this->assertNull($this->proposalFor($pending));
        $this->assertNull($this->proposalFor($noRule));
    }

    public function test_a_student_already_enrolled_in_the_target_year_gets_no_proposal(): void
    {
        $enrollment = $this->enroll($this->grades['first'], 'Reprobado');
        $this->enroll($this->grades['first'], null, ['student_id' => $enrollment->student_id], $this->target);

        $this->prepareAs($this->administrator());

        $this->assertNull($this->proposalFor($enrollment));
    }

    public function test_it_copies_career_shift_and_section(): void
    {
        // La carrera se conserva si el grado siguiente (Tercero) la exige y la ofrece (especificación 10).
        $career = Career::factory()->offeredIn([$this->grades['third']])->create();
        $shift = Shift::factory()->create();
        $section = Section::factory()->create();
        $enrollment = $this->enroll($this->grades['first'], 'Aprobado', ['career_id' => $career->id, 'shift_id' => $shift->id, 'section_id' => $section->id]);

        $this->prepareAs($this->administrator());

        $proposal = $this->proposalFor($enrollment);
        $this->assertSame([$career->id, $shift->id, $section->id], [$proposal->career_id, $proposal->shift_id, $proposal->section_id]);
    }

    public function test_the_target_must_be_a_later_year(): void
    {
        $admin = $this->administrator();
        $this->enroll($this->grades['first'], 'Aprobado');
        $earlier = AcademicYear::factory()->create(['year' => 2025]);

        foreach ([$this->source->id, $earlier->id, 999999] as $target) {
            $this->actingAs($admin)->post($this->base().'/preparar', ['target_academic_year_id' => $target])->assertSessionHasErrors('target_academic_year_id');
        }

        $this->actingAs($admin)->post($this->base().'/preparar', [])->assertSessionHasErrors('target_academic_year_id');
        $this->assertSame(0, EnrollmentProposal::query()->count());
    }

    public function test_preparing_twice_does_not_duplicate_or_overwrite_an_edited_proposal(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enroll($this->grades['first'], 'Aprobado');
        $this->prepareAs($admin);
        $proposal = $this->proposalFor($enrollment);
        $proposal->forceFill(['grade_id' => $this->grades['second']->id, 'notes' => 'Corregida'])->save();
        $this->enroll($this->grades['first'], 'Reprobado');

        $this->prepareAs($admin);
        $this->prepareAs($admin);

        $this->assertSame(2, EnrollmentProposal::query()->count());
        $this->assertSame($this->grades['second']->id, $proposal->fresh()->grade_id);
        $this->assertSame('Corregida', $proposal->fresh()->notes);
    }

    public function test_the_service_reports_every_count(): void
    {
        $admin = $this->administrator();
        $this->enroll($this->grades['first'], 'Aprobado');
        $this->enroll($this->grades['first'], 'Reprobado');
        $this->enroll($this->grades['third'], 'Aprobado');
        $this->enroll($this->grades['sixth'], 'Aprobado');
        $this->enroll($this->grades['first']);
        Enrollment::factory()->withdrawn()->create(['academic_year_id' => $this->source->id, 'grade_id' => $this->grades['first']->id]);
        $already = $this->enroll($this->grades['first'], 'Aprobado');
        $this->enroll($this->grades['first'], null, ['student_id' => $already->student_id], $this->target);

        $service = app(EnrollmentTransition::class);
        $expected = ['created' => 2, 'existing' => 0, 'graduated' => 1, 'withdrawn' => 1, 'pending' => 1, 'without_rule' => 1, 'already_enrolled' => 1];

        $this->assertSame($expected, $service->preview($this->source, $this->target));
        $this->assertSame($expected, $service->prepare($this->source, $this->target, $admin));
        $this->assertSame(['created' => 0, 'existing' => 2] + $expected, $service->prepare($this->source, $this->target, $admin));
    }

    public function test_the_preview_page_shows_the_counts_without_writing(): void
    {
        $admin = $this->administrator();
        $this->enroll($this->grades['first'], 'Aprobado');

        $this->actingAs($admin)->get($this->base().'/preparar')->assertOk()->assertSee((string) $this->target->year);
        $this->actingAs($admin)->get($this->base().'/preparar?target='.$this->target->id)
            ->assertOk()
            ->assertSee('Prematrículas por generar');

        $this->assertSame(0, EnrollmentProposal::query()->count());
    }

    public function test_the_flash_message_after_preparing_shows_the_counts(): void
    {
        $this->enroll($this->grades['first'], 'Aprobado');

        $this->actingAs($this->administrator())->post($this->base().'/preparar', ['target_academic_year_id' => $this->target->id])
            ->assertRedirect($this->base().'/propuestas')
            ->assertSessionHas('status');
    }

    public function test_the_suggested_enrollment_date_is_january_20_of_a_past_target_year(): void
    {
        $this->enroll($this->grades['first'], 'Aprobado');
        $admin = $this->administrator();
        $this->prepareAs($admin);

        $this->travelTo(now()->setDate(2036, 3, 1));

        $this->actingAs($admin)->get($this->base().'/propuestas')->assertOk()
            ->assertSee('value="2035-01-20" max="2036-03-01"', false);
    }

    public function test_the_suggested_enrollment_date_is_today_when_january_20_of_the_target_is_future(): void
    {
        $this->enroll($this->grades['first'], 'Aprobado');
        $admin = $this->administrator();
        $this->prepareAs($admin);

        $this->travelTo(now()->setDate(2035, 1, 10));

        $this->actingAs($admin)->get($this->base().'/propuestas')->assertOk()
            ->assertSee('value="2035-01-10" max="2035-01-10"', false);

        $this->travelTo(now()->setDate(2035, 1, 20));

        $this->actingAs($admin)->get($this->base().'/propuestas')->assertOk()
            ->assertSee('value="2035-01-20" max="2035-01-20"', false);
    }

    // --- Propuesta manual ---------------------------------------------------------------

    public function test_a_manual_proposal_can_be_created_for_a_withdrawn_enrollment(): void
    {
        $admin = $this->administrator();
        $withdrawn = Enrollment::factory()->withdrawn()->create(['academic_year_id' => $this->source->id, 'grade_id' => $this->grades['first']->id]);

        $this->actingAs($admin)->get($this->base().'/propuestas/crear?enrollment_id='.$withdrawn->id.'&target='.$this->target->id)->assertOk();
        $this->actingAs($admin)->post($this->base().'/propuestas', [
            'source_enrollment_id' => $withdrawn->id,
            'target_academic_year_id' => $this->target->id,
            'decision' => 'Matricular',
            'grade_id' => $this->grades['first']->id,
            'notes' => 'Regresa',
        ])->assertRedirect($this->base().'/propuestas');

        $proposal = $this->proposalFor($withdrawn);
        $this->assertSame($this->grades['first']->id, $proposal->grade_id);
        $this->assertSame($withdrawn->student_id, $proposal->student_id);
        $this->assertSame($admin->id, $proposal->created_by);
        $this->assertSame('Regresa', $proposal->notes);
        $this->assertSame(ProposalStatus::Proposed, $proposal->status);
    }

    public function test_a_manual_proposal_is_rejected_when_one_exists_or_the_data_is_invalid(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enroll($this->grades['first'], 'Aprobado');
        $other = Enrollment::factory()->create();
        $inactive = Grade::factory()->inactive()->create();
        $payload = ['source_enrollment_id' => $enrollment->id, 'target_academic_year_id' => $this->target->id, 'decision' => 'Matricular', 'grade_id' => $this->grades['first']->id];

        $this->actingAs($admin)->post($this->base().'/propuestas', $payload)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($this->base().'/propuestas', $payload)->assertSessionHasErrors('source_enrollment_id');
        $this->actingAs($admin)->post($this->base().'/propuestas', ['source_enrollment_id' => $other->id] + $payload)->assertSessionHasErrors('source_enrollment_id');

        $fresh = $this->enroll($this->grades['first'], 'Aprobado');
        $this->actingAs($admin)->post($this->base().'/propuestas', ['source_enrollment_id' => $fresh->id, 'grade_id' => $inactive->id] + $payload)->assertSessionHasErrors('grade_id');
        $this->actingAs($admin)->post($this->base().'/propuestas', ['source_enrollment_id' => $fresh->id, 'grade_id' => ''] + $payload)->assertSessionHasErrors('grade_id');
        $this->actingAs($admin)->post($this->base().'/propuestas', ['source_enrollment_id' => $fresh->id, 'target_academic_year_id' => $this->source->id] + $payload)->assertSessionHasErrors('target_academic_year_id');
        $this->actingAs($admin)->post($this->base().'/propuestas', ['source_enrollment_id' => $fresh->id, 'decision' => 'Otra'] + $payload)->assertSessionHasErrors('decision');
        $this->assertSame(1, EnrollmentProposal::query()->count());
    }

    public function test_a_manual_proposal_without_enrolling_does_not_need_a_grade(): void
    {
        $enrollment = $this->enroll($this->grades['first'], 'Aprobado');

        $this->actingAs($this->administrator())->post($this->base().'/propuestas', [
            'source_enrollment_id' => $enrollment->id,
            'target_academic_year_id' => $this->target->id,
            'decision' => 'No continúa',
            'notes' => 'Se traslada',
        ])->assertSessionHasNoErrors();

        $this->assertSame(ProposalDecision::DoesNotContinue, $this->proposalFor($enrollment)->decision);
    }

    public function test_the_unproposed_enrollments_view_lists_them_with_a_link(): void
    {
        $admin = $this->administrator();
        $withdrawn = Enrollment::factory()->withdrawn()->create(['academic_year_id' => $this->source->id, 'grade_id' => $this->grades['first']->id]);
        $withProposal = $this->enroll($this->grades['first'], 'Aprobado');
        EnrollmentProposal::factory()->create(['source_enrollment_id' => $withProposal->id, 'target_academic_year_id' => $this->target->id]);

        $this->actingAs($admin)->get($this->base().'/propuestas?vista=sin-propuesta')
            ->assertOk()
            ->assertSee($withdrawn->student->last_names)
            ->assertDontSee($withProposal->student->last_names)
            ->assertSee('enrollment_id='.$withdrawn->id, false);
    }

    // --- Editar -------------------------------------------------------------------------

    private function proposed(Grade $grade, array $attributes = []): EnrollmentProposal
    {
        $source = $this->enroll($grade, 'Aprobado');

        return EnrollmentProposal::factory()->create(array_merge([
            'source_enrollment_id' => $source->id,
            'target_academic_year_id' => $this->target->id,
            'grade_id' => $this->grades['third']->id,
        ], $attributes));
    }

    public function test_a_proposal_can_be_edited_including_a_career_change(): void
    {
        $admin = $this->administrator();
        $old = Career::factory()->create();
        $new = Career::factory()->create();
        $proposal = $this->proposed($this->grades['first'], ['career_id' => $old->id]);

        $this->actingAs($admin)->get($this->base()."/propuestas/{$proposal->id}/editar")->assertOk();
        $this->actingAs($admin)->put($this->base()."/propuestas/{$proposal->id}", [
            'decision' => 'Matricular',
            'grade_id' => $this->grades['second']->id,
            'career_id' => $new->id,
            'notes' => 'Cambia de carrera',
        ])->assertRedirect($this->base().'/propuestas');

        $proposal->refresh();
        $this->assertSame($this->grades['second']->id, $proposal->grade_id);
        $this->assertSame($new->id, $proposal->career_id);
        $this->assertNull($proposal->shift_id);
        $this->assertSame('Cambia de carrera', $proposal->notes);
        $this->assertSame($admin->id, $proposal->updated_by);
    }

    public function test_inactive_catalogs_are_rejected_but_the_current_ones_are_kept(): void
    {
        $admin = $this->administrator();
        $inactiveCareer = Career::factory()->inactive()->create();
        $inactiveGrade = Grade::factory()->inactive()->create();
        $currentInactive = Section::factory()->inactive()->create();
        $proposal = $this->proposed($this->grades['first'], ['section_id' => $currentInactive->id]);
        $payload = ['decision' => 'Matricular', 'grade_id' => $this->grades['third']->id, 'section_id' => $currentInactive->id];

        $this->actingAs($admin)->put($this->base()."/propuestas/{$proposal->id}", ['career_id' => $inactiveCareer->id] + $payload)->assertSessionHasErrors('career_id');
        $this->actingAs($admin)->put($this->base()."/propuestas/{$proposal->id}", ['grade_id' => $inactiveGrade->id] + $payload)->assertSessionHasErrors('grade_id');
        $this->actingAs($admin)->put($this->base()."/propuestas/{$proposal->id}", $payload + ['notes' => 'Igual'])->assertSessionHasNoErrors();
        $this->assertSame($currentInactive->id, $proposal->fresh()->section_id);
    }

    public function test_a_confirmed_proposal_cannot_be_edited_discarded_or_restored(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first'], ['decision' => 'No continúa']);
        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()]);
        $this->assertSame(ProposalStatus::Confirmed, $proposal->fresh()->status);

        $this->actingAs($admin)->get($this->base()."/propuestas/{$proposal->id}/editar")->assertRedirect();
        $this->actingAs($admin)->put($this->base()."/propuestas/{$proposal->id}", ['decision' => 'Matricular', 'grade_id' => $this->grades['second']->id])->assertSessionHasErrors('proposal');
        $this->actingAs($admin)->patch($this->base()."/propuestas/{$proposal->id}/descartar")->assertSessionHasErrors('proposal');
        $this->actingAs($admin)->patch($this->base()."/propuestas/{$proposal->id}/restaurar")->assertSessionHasErrors('proposal');

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Confirmed, $proposal->status);
        $this->assertSame(ProposalDecision::DoesNotContinue, $proposal->decision);
    }

    public function test_a_discarded_proposal_cannot_be_edited_but_can_be_restored(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);

        $this->actingAs($admin)->patch($this->base()."/propuestas/{$proposal->id}/descartar")->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(ProposalStatus::Discarded, $proposal->fresh()->status);
        $this->assertSame($admin->id, $proposal->fresh()->updated_by);

        $this->actingAs($admin)->put($this->base()."/propuestas/{$proposal->id}", ['decision' => 'Matricular', 'grade_id' => $this->grades['second']->id])->assertSessionHasErrors('proposal');
        $this->actingAs($admin)->patch($this->base()."/propuestas/{$proposal->id}/descartar")->assertSessionHasErrors('proposal');

        $this->actingAs($admin)->patch($this->base()."/propuestas/{$proposal->id}/restaurar")->assertSessionHasNoErrors();
        $this->assertSame(ProposalStatus::Proposed, $proposal->fresh()->status);
        $this->actingAs($admin)->patch($this->base()."/propuestas/{$proposal->id}/restaurar")->assertSessionHasErrors('proposal');
    }

    public function test_a_discarded_proposal_is_not_confirmed(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first'], ['status' => 'Descartada']);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()])->assertSessionHas('status');

        $this->assertSame(ProposalStatus::Discarded, $proposal->fresh()->status);
        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
    }

    public function test_a_proposal_of_another_year_gives_404(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);
        $other = AcademicYear::factory()->create(['year' => 2030]);

        $this->actingAs($admin)->get("/cierre-de-ano/{$other->id}/propuestas/{$proposal->id}/editar")->assertNotFound();
        $this->actingAs($admin)->patch("/cierre-de-ano/{$other->id}/propuestas/{$proposal->id}/descartar")->assertNotFound();
        $this->actingAs($admin)->post("/cierre-de-ano/{$other->id}/propuestas/{$proposal->id}/confirmar", ['enrolled_on' => now()->toDateString()])->assertNotFound();
        $this->actingAs($admin)->get($this->base().'/propuestas/1abc/editar')->assertNotFound();
    }

    // --- Confirmar ----------------------------------------------------------------------

    public function test_confirming_creates_the_enrollment_with_origin_status_and_date(): void
    {
        $admin = $this->administrator();
        // La propuesta va a Tercero: una carrera solo se matricula en un grado que la exige y la ofrece (especificación 10).
        $career = Career::factory()->offeredIn([$this->grades['third']])->create();
        $shift = Shift::factory()->create();
        $section = Section::factory()->create();
        $proposal = $this->proposed($this->grades['first'], ['career_id' => $career->id, 'shift_id' => $shift->id, 'section_id' => $section->id]);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => '2026-12-01'])
            ->assertRedirect($this->base().'/propuestas')
            ->assertSessionHas('status');

        $proposal->refresh();
        $enrollment = $proposal->createdEnrollment;
        $this->assertSame(ProposalStatus::Confirmed, $proposal->status);
        $this->assertSame($admin->id, $proposal->confirmed_by);
        $this->assertNotNull($proposal->confirmed_at);
        $this->assertNotNull($enrollment);
        $this->assertSame($proposal->student_id, $enrollment->student_id);
        $this->assertSame($this->target->id, $enrollment->academic_year_id);
        $this->assertSame($this->grades['third']->id, $enrollment->grade_id);
        $this->assertSame([$career->id, $shift->id, $section->id], [$enrollment->career_id, $enrollment->shift_id, $enrollment->section_id]);
        $this->assertSame($proposal->source_enrollment_id, $enrollment->previous_enrollment_id);
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);
        $this->assertSame('2026-12-01', $enrollment->enrolled_on->toDateString());
        $this->assertNull($enrollment->academic_result);
    }

    public function test_confirming_a_single_proposal_uses_its_own_route(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);

        $this->actingAs($admin)->post($this->base()."/propuestas/{$proposal->id}/confirmar", ['enrolled_on' => now()->toDateString()])->assertSessionHas('status');

        $this->assertNotNull($proposal->fresh()->created_enrollment_id);
    }

    public function test_the_date_defaults_to_today_when_not_sent(): void
    {
        $proposal = $this->proposed($this->grades['first']);

        $this->actingAs($this->administrator())->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id]])->assertSessionHasNoErrors();

        $this->assertSame(now()->toDateString(), $proposal->fresh()->createdEnrollment->enrolled_on->toDateString());
    }

    public function test_a_future_or_malformed_date_is_rejected_and_nothing_is_confirmed(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);

        foreach ([now()->addDay()->toDateString(), '01/12/2026', 'mañana'] as $date) {
            $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => $date])->assertSessionHasErrors('enrolled_on');
        }

        $this->assertSame(ProposalStatus::Proposed, $proposal->fresh()->status);
        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
    }

    public function test_confirming_requires_a_valid_selection(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['enrolled_on' => now()->toDateString()])->assertSessionHasErrors('proposals');
        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => ['abc'], 'enrolled_on' => now()->toDateString()])->assertSessionHasErrors('proposals.0');
    }

    public function test_confirming_twice_does_not_create_two_enrollments(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);
        $payload = ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()];

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $payload);
        $firstId = $proposal->fresh()->created_enrollment_id;
        $second = $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', $payload);

        $second->assertSessionHas('transition_result', fn (array $result) => $result['skipped'] === 1 && $result['created'] === 0);
        $this->assertSame(1, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
        $this->assertSame($firstId, $proposal->fresh()->created_enrollment_id);
    }

    public function test_an_existing_target_enrollment_is_linked_not_duplicated(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first'], ['notes' => 'Original']);
        $existing = $this->enroll($this->grades['second'], null, ['student_id' => $proposal->student_id], $this->target);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()])
            ->assertSessionHas('transition_result', fn (array $result) => $result['linked'] === 1 && $result['created'] === 0);

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Confirmed, $proposal->status);
        $this->assertSame($existing->id, $proposal->created_enrollment_id);
        $this->assertStringContainsString('ya estaba matriculado', $proposal->notes);
        $this->assertSame(1, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
        $this->assertNull($existing->fresh()->previous_enrollment_id);
        $this->assertSame($this->grades['second']->id, $existing->fresh()->grade_id);
    }

    public function test_an_existing_enrollment_already_linked_to_another_proposal_fails(): void
    {
        $admin = $this->administrator();
        $first = $this->proposed($this->grades['first']);
        $existing = $this->enroll($this->grades['second'], null, ['student_id' => $first->student_id], $this->target);
        $first->forceFill(['created_enrollment_id' => $existing->id, 'status' => 'Confirmada', 'confirmed_at' => now(), 'confirmed_by' => $admin->id])->save();
        // Segunda propuesta (de otra matrícula de origen) del mismo estudiante.
        $olderYear = AcademicYear::factory()->create(['year' => 2025]);
        $secondSource = $this->enroll($this->grades['first'], 'Aprobado', ['student_id' => $first->student_id], $olderYear);
        $second = EnrollmentProposal::factory()->create(['source_enrollment_id' => $secondSource->id, 'target_academic_year_id' => $this->target->id, 'grade_id' => $this->grades['first']->id]);

        $this->actingAs($admin)->post("/cierre-de-ano/{$olderYear->id}/propuestas/confirmar", ['proposals' => [$second->id], 'enrolled_on' => now()->toDateString()])
            ->assertSessionHas('transition_result', fn (array $result) => count($result['failed']) === 1 && $result['linked'] === 0);

        $this->assertSame(ProposalStatus::Proposed, $second->fresh()->status);
        $this->assertNull($second->fresh()->created_enrollment_id);
    }

    public function test_does_not_continue_is_confirmed_without_creating_an_enrollment(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first'], ['decision' => 'No continúa']);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()])
            ->assertSessionHas('transition_result', fn (array $result) => $result['no_continue'] === 1 && $result['created'] === 0);

        $proposal->refresh();
        $this->assertSame(ProposalStatus::Confirmed, $proposal->status);
        $this->assertNull($proposal->created_enrollment_id);
        $this->assertSame($admin->id, $proposal->confirmed_by);
        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
    }

    public function test_an_inactive_grade_or_catalog_makes_the_proposal_fail_with_a_reason(): void
    {
        $admin = $this->administrator();
        $inactiveGrade = Grade::factory()->inactive()->create(['name' => 'Cerrado']);
        $inactiveCareer = Career::factory()->inactive()->create();
        $inactiveShift = Shift::factory()->inactive()->create();
        $inactiveSection = Section::factory()->inactive()->create();
        $proposals = [
            $this->proposed($this->grades['first'], ['grade_id' => $inactiveGrade->id]),
            $this->proposed($this->grades['first'], ['career_id' => $inactiveCareer->id]),
            $this->proposed($this->grades['first'], ['shift_id' => $inactiveShift->id]),
            $this->proposed($this->grades['first'], ['section_id' => $inactiveSection->id]),
        ];

        $response = $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => array_map(fn ($p) => $p->id, $proposals), 'enrolled_on' => now()->toDateString()]);

        $response->assertSessionHas('transition_result', function (array $result) {
            return count($result['failed']) === 4 && $result['created'] === 0 && collect($result['failed'])->every(fn ($f) => filled($f['reason']) && filled($f['student']));
        });
        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());

        foreach ($proposals as $proposal) {
            $this->assertSame(ProposalStatus::Proposed, $proposal->fresh()->status);
        }
    }

    public function test_a_batch_with_mixed_results_reports_every_count(): void
    {
        $admin = $this->administrator();
        $created = $this->proposed($this->grades['first']);
        $linked = $this->proposed($this->grades['first']);
        $this->enroll($this->grades['second'], null, ['student_id' => $linked->student_id], $this->target);
        $skipped = $this->proposed($this->grades['first'], ['status' => 'Descartada']);
        $noContinue = $this->proposed($this->grades['first'], ['decision' => 'No continúa']);
        $failed = $this->proposed($this->grades['first'], ['grade_id' => Grade::factory()->inactive()->create()->id]);

        $response = $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', [
            'proposals' => [$created->id, $linked->id, $skipped->id, $noContinue->id, $failed->id],
            'enrolled_on' => now()->toDateString(),
        ]);

        $response->assertSessionHas('transition_result', fn (array $result) => $result['created'] === 1
            && $result['linked'] === 1
            && $result['skipped'] === 1
            && $result['no_continue'] === 1
            && count($result['failed']) === 1
            && $result['failed'][0]['proposal'] === $failed->id);

        $this->assertSame(ProposalStatus::Proposed, $failed->fresh()->status);
        $this->assertSame(ProposalStatus::Confirmed, $created->fresh()->status);
    }

    public function test_the_result_of_a_batch_is_shown_on_the_list(): void
    {
        $admin = $this->administrator();
        $failed = $this->proposed($this->grades['first'], ['grade_id' => Grade::factory()->inactive()->create()->id]);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$failed->id], 'enrolled_on' => now()->toDateString()]);

        $this->actingAs($admin)->get($this->base().'/propuestas')
            ->assertOk()
            ->assertSee('No se pudo confirmar')
            ->assertSee($failed->student->last_names);
    }

    public function test_the_service_confirms_through_the_public_api(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);

        $result = app(EnrollmentTransition::class)->confirm([$proposal->id], '2035-02-01', $admin);

        $this->assertSame(['created' => 1, 'linked' => 0, 'skipped' => 0, 'no_continue' => 0, 'failed' => [], 'warnings' => []], $result);
    }

    // --- Cargos y cobros ----------------------------------------------------------------

    private function snapshotFinancials(): array
    {
        return [
            DB::table('charges')->orderBy('id')->get()->toArray(),
            DB::table('payments')->orderBy('id')->get()->toArray(),
            DB::table('receipts')->orderBy('id')->get()->toArray(),
            DB::table('fees')->orderBy('id')->get()->toArray(),
        ];
    }

    public function test_confirming_creates_no_charges_and_leaves_the_source_year_untouched(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        $source = $scenario['year'];
        $target = AcademicYear::factory()->create(['year' => 2028]);
        $grade = $scenario['grade'];
        $next = Grade::factory()->create(['name' => 'Segundo B']);
        $grade->forceFill(['next_grade_id' => $next->id])->save();

        app(EnrollmentChargeGenerator::class)->generate($scenario['enrollment'], $admin);
        $chargeIds = $scenario['enrollment']->charges()->orderBy('id')->pluck('id')->all();
        app(PaymentRegistrar::class)->register($scenario['student'], [$chargeIds[0] => '500.00', $chargeIds[1] => '300.00'], PaymentMethod::Cash, null, (string) Str::uuid(), $admin);
        DB::table('enrollments')->where('id', $scenario['enrollment']->id)->update(['academic_result' => 'Aprobado', 'result_recorded_at' => now(), 'result_recorded_by' => $admin->id]);

        $before = $this->snapshotFinancials();
        $this->assertCount(12, $before[0]);

        $this->actingAs($admin)->post("/cierre-de-ano/{$source->id}/preparar", ['target_academic_year_id' => $target->id])->assertSessionHasNoErrors();
        $proposal = EnrollmentProposal::query()->firstOrFail();
        $this->assertSame($next->id, $proposal->grade_id);
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->id}/propuestas/confirmar", ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()])->assertSessionHasNoErrors();

        $newEnrollment = $proposal->fresh()->createdEnrollment;
        $this->assertNotNull($newEnrollment);
        $this->assertSame(0, $newEnrollment->charges()->count());
        $this->assertEquals($before, $this->snapshotFinancials());

        // Generar cargos después usa las tarifas del año destino.
        $monthly = $scenario['concepts']['monthly'];
        foreach (['enrollment', 'books', 'monthly'] as $key) {
            Fee::factory()->create([
                'academic_year_id' => $target->id,
                'grade_id' => $next->id,
                'career_id' => null,
                'charge_concept_id' => $scenario['concepts'][$key]->id,
                'amount' => ['enrollment' => '600.00', 'books' => '1300.00', 'monthly' => '900.00'][$key],
            ]);
        }

        app(EnrollmentChargeGenerator::class)->generate($newEnrollment, $admin);

        $this->assertSame(12, $newEnrollment->charges()->count());
        $this->assertSame('900.00', $newEnrollment->charges()->where('charge_concept_id', $monthly->id)->first()->amount);
        $this->assertSame(12, DB::table('charges')->where('enrollment_id', $scenario['enrollment']->id)->count());
        $this->assertEquals($before[0], DB::table('charges')->where('enrollment_id', $scenario['enrollment']->id)->orderBy('id')->get()->toArray());
        $this->assertEquals($before[1], DB::table('payments')->orderBy('id')->get()->toArray());
        $this->assertEquals($before[2], DB::table('receipts')->orderBy('id')->get()->toArray());
    }

    public function test_an_old_debt_can_still_be_collected_after_closing_the_year_and_confirming(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        app(EnrollmentChargeGenerator::class)->generate($scenario['enrollment'], $admin);
        $charge = $scenario['enrollment']->charges()->orderBy('id')->firstOrFail();
        $this->closeYear($scenario['year']);

        $receipt = app(PaymentRegistrar::class)->register($scenario['student'], [$charge->id => '200.00'], PaymentMethod::Cash, null, (string) Str::uuid(), $admin);

        $this->assertSame('200.00', $receipt->total);
        $this->assertSame('300.00', $charge->fresh()->pendingTotal());
    }

    // --- Saldo informativo --------------------------------------------------------------

    public function test_the_list_shows_the_previous_balance_with_a_partial_payment_and_a_voided_receipt(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        $target = AcademicYear::factory()->create(['year' => 2028]);
        app(EnrollmentChargeGenerator::class)->generate($scenario['enrollment'], $admin);
        $chargeIds = $scenario['enrollment']->charges()->orderBy('id')->pluck('id')->all();
        $registrar = app(PaymentRegistrar::class);
        $registrar->register($scenario['student'], [$chargeIds[0] => '300.00'], PaymentMethod::Cash, null, (string) Str::uuid(), $admin);
        $voided = $registrar->register($scenario['student'], [$chargeIds[1] => '1250.50'], PaymentMethod::Cash, null, (string) Str::uuid(), $admin);
        $this->actingAs($admin)->patch(route('receipts.void', $voided), ['void_reason' => 'Error'])->assertSessionHasNoErrors();
        EnrollmentProposal::factory()->create([
            'source_enrollment_id' => $scenario['enrollment']->id,
            'target_academic_year_id' => $target->id,
            'grade_id' => $scenario['grade']->id,
        ]);

        // 500.00 + 1,250.50 + 10 x 800.00 = 9,750.50; pagado vigente 300.00.
        $this->actingAs($admin)->get("/cierre-de-ano/{$scenario['year']->id}/propuestas?status=Propuesta")
            ->assertOk()
            ->assertSee('L 9,450.50');
    }

    public function test_the_balance_ignores_charges_of_the_target_year(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        $target = AcademicYear::factory()->create(['year' => 2028]);
        app(EnrollmentChargeGenerator::class)->generate($scenario['enrollment'], $admin);
        EnrollmentProposal::factory()->create(['source_enrollment_id' => $scenario['enrollment']->id, 'target_academic_year_id' => $target->id, 'grade_id' => $scenario['grade']->id]);
        $laterEnrollment = Enrollment::factory()->create(['student_id' => $scenario['student']->id, 'academic_year_id' => $target->id, 'grade_id' => $scenario['grade']->id]);
        Charge::factory()->create(['student_id' => $scenario['student']->id, 'enrollment_id' => $laterEnrollment->id, 'amount' => '777.00']);

        $balances = app(EnrollmentTransition::class)->previousBalances(EnrollmentProposal::query()->get());

        $this->assertSame('9750.50', $balances[$scenario['student']->id]);
    }

    public function test_the_list_does_not_run_a_query_per_proposal(): void
    {
        $admin = $this->administrator();
        $this->proposed($this->grades['first']);
        $this->actingAs($admin)->get($this->base().'/propuestas')->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($admin)->get($this->base().'/propuestas')->assertOk();
        $few = count(DB::getQueryLog());

        for ($i = 0; $i < 8; $i++) {
            $this->proposed($this->grades['first']);
        }

        DB::flushQueryLog();
        $this->actingAs($admin)->get($this->base().'/propuestas')->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }

    // --- Listado y filtros --------------------------------------------------------------

    public function test_the_list_filters_by_grade_status_and_decision(): void
    {
        $admin = $this->administrator();
        $inFirst = $this->proposed($this->grades['first']);
        $discarded = $this->proposed($this->grades['second'], ['status' => 'Descartada']);
        $noContinue = $this->proposed($this->grades['second'], ['decision' => 'No continúa']);

        $name = fn (EnrollmentProposal $p) => $p->student->last_names;

        $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->grades['first']->id)
            ->assertSee($name($inFirst))->assertDontSee($name($discarded))->assertDontSee($name($noContinue));
        $this->actingAs($admin)->get($this->base().'/propuestas?status=Descartada')
            ->assertSee($name($discarded))->assertDontSee($name($inFirst));
        $this->actingAs($admin)->get($this->base().'/propuestas?decision='.urlencode('No continúa'))
            ->assertSee($name($noContinue))->assertDontSee($name($inFirst));
        $this->actingAs($admin)->get($this->base().'/propuestas?status=Inventado&grade_id=abc')->assertOk()
            ->assertSee('Revisar')->assertDontSee($name($inFirst));
        $this->actingAs($admin)->get($this->base().'/propuestas?status=Inventado&decision=Otra&grade_id='.$this->grades['first']->id)->assertOk()
            ->assertSee($name($inFirst))->assertDontSee($name($discarded))->assertDontSee($name($noContinue));
    }

    public function test_the_list_shows_origin_and_proposal_data(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first'], ['notes' => 'Nota visible']);

        $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->grades['first']->id)
            ->assertOk()
            ->assertSee($proposal->student->last_names)
            ->assertSee('Primero')
            ->assertSee('Aprobado')
            ->assertSee('Tercero')
            ->assertSee('Matricular')
            ->assertSee('Prematriculado')
            ->assertSee('Nota visible');
    }

    public function test_the_list_shows_an_empty_message(): void
    {
        $this->actingAs($this->administrator())->get($this->base().'/propuestas')->assertOk()->assertSee('No hay matrículas ni prematrículas');
    }

    public function test_the_list_page_works_with_only_the_confirm_permission_and_hides_editing(): void
    {
        $proposal = $this->proposed($this->grades['first']);
        $confirmer = $this->userWith(['enrollment-transition.confirm']);
        $preparer = $this->userWith(['enrollment-transition.prepare']);

        $this->actingAs($confirmer)->get($this->base().'/propuestas?grade_id='.$this->grades['first']->id)->assertOk()->assertSee('Confirmar matrícula de los marcados')->assertDontSee('/editar', false);
        $this->actingAs($preparer)->get($this->base().'/propuestas?grade_id='.$this->grades['first']->id)->assertOk()->assertSee('/editar', false)->assertDontSee('Confirmar matrícula de los marcados');
        $this->assertNotNull($proposal);
    }

    // --- Cerrar y reabrir ---------------------------------------------------------------

    public function test_the_close_form_shows_how_many_are_pending(): void
    {
        $admin = $this->administrator();
        $this->enroll($this->grades['first']);
        $this->enroll($this->grades['first']);
        $this->enroll($this->grades['first'], 'Aprobado');

        $this->actingAs($admin)->get($this->base().'/cerrar')->assertOk()->assertSee('2 matrículas siguen sin resultado');
    }

    public function test_closing_stores_author_and_date_and_blocks_recording_results(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enroll($this->grades['first']);

        $this->actingAs($admin)->post($this->base().'/cerrar')->assertRedirect()->assertSessionHas('status');

        $year = $this->source->fresh();
        $this->assertTrue($year->resultsAreClosed());
        $this->assertSame($admin->id, $year->results_closed_by);
        $this->assertNotNull($year->results_closed_at);

        $this->actingAs($admin)->put($this->base().'/resultados', $this->resultsPayload([$enrollment->id => ['result' => 'Aprobado']]))->assertSessionHasErrors('results');
        $this->assertNull($enrollment->fresh()->academic_result);
        $this->actingAs($admin)->post($this->base().'/cerrar')->assertSessionHasErrors('year');
        $this->actingAs($admin)->get($this->base().'/cerrar')->assertRedirect();
    }

    public function test_closing_does_not_affect_proposals_or_collections(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);
        $before = EnrollmentProposal::query()->first()->toArray();

        $this->actingAs($admin)->post($this->base().'/cerrar')->assertSessionHasNoErrors();

        $this->assertEquals($before, EnrollmentProposal::query()->first()->toArray());
        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(ProposalStatus::Confirmed, $proposal->fresh()->status);
    }

    public function test_reopening_requires_a_reason_and_then_allows_recording(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enroll($this->grades['first']);
        $this->closeYear($this->source);

        $this->actingAs($admin)->get($this->base().'/reabrir')->assertOk();
        $this->actingAs($admin)->post($this->base().'/reabrir', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post($this->base().'/reabrir', ['reason' => str_repeat('a', 256)])->assertSessionHasErrors('reason');
        $this->assertTrue($this->source->fresh()->resultsAreClosed());

        $this->actingAs($admin)->post($this->base().'/reabrir', ['reason' => 'Corrección de actas'])->assertSessionHasNoErrors()->assertSessionHas('status');

        $year = $this->source->fresh();
        $this->assertFalse($year->resultsAreClosed());
        $this->assertNull($year->results_closed_by);
        $this->assertSame($admin->id, $year->results_reopened_by);
        $this->assertNotNull($year->results_reopened_at);
        $this->assertSame('Corrección de actas', $year->results_reopen_reason);

        $this->actingAs($admin)->put($this->base().'/resultados', $this->resultsPayload([$enrollment->id => ['result' => 'Aprobado']]))->assertSessionHasNoErrors();
        $this->assertSame(AcademicResult::Approved, $enrollment->fresh()->academic_result);
    }

    public function test_reopening_an_open_year_is_rejected(): void
    {
        $this->actingAs($this->administrator())->post($this->base().'/reabrir', ['reason' => 'Motivo'])->assertSessionHasErrors('year');
        $this->assertNull($this->source->fresh()->results_reopened_at);
    }

    // --- Regreso tras años --------------------------------------------------------------

    public function test_a_student_returning_after_years_is_enrolled_by_hand_keeping_the_old_enrollment(): void
    {
        $admin = $this->administrator();
        $year2024 = AcademicYear::factory()->create(['year' => 2024]);
        $returning = Student::factory()->create();
        $old = Enrollment::factory()->create(['student_id' => $returning->id, 'academic_year_id' => $year2024->id, 'grade_id' => $this->grades['first']->id, 'enrolled_on' => '2024-01-15']);
        $before = DB::table('enrollments')->where('id', $old->id)->first();

        $this->actingAs($admin)->post("/students/{$returning->id}/enrollments", [
            'academic_year_id' => $this->target->id,
            'grade_id' => $this->grades['second']->id,
            'enrolled_on' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Enrollment::query()->where('student_id', $returning->id)->count());
        $this->assertEquals($before, DB::table('enrollments')->where('id', $old->id)->first());
        $this->assertSame(1, Student::query()->where('id', $returning->id)->count());
    }

    // --- Permisos -----------------------------------------------------------------------

    public function test_every_route_requires_its_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $proposal = $this->proposed($this->grades['first']);
        $id = $proposal->id;
        $b = $this->base();
        $manage = ['academic-results.manage'];
        $prepare = ['enrollment-transition.prepare'];
        $confirm = ['enrollment-transition.confirm'];
        $routes = [
            ['get', "$b/preparar", $prepare],
            ['post', "$b/preparar", $prepare],
            ['get', "$b/propuestas/crear", $prepare],
            ['post', "$b/propuestas", $prepare],
            ['get', "$b/propuestas/$id/editar", $prepare],
            ['put', "$b/propuestas/$id", $prepare],
            ['patch', "$b/propuestas/$id/descartar", $prepare],
            ['patch', "$b/propuestas/$id/restaurar", $prepare],
            ['post', "$b/propuestas/confirmar", $confirm],
            ['post', "$b/propuestas/$id/confirmar", $confirm],
            ['get', "$b/cerrar", $manage],
            ['post', "$b/cerrar", $manage],
            ['get', "$b/reabrir", $manage],
            ['post', "$b/reabrir", $manage],
        ];
        $all = ['academic-results.manage', 'enrollment-transition.prepare', 'enrollment-transition.confirm'];

        foreach ($routes as [$method, $uri]) {
            $this->{$method}($uri)->assertRedirect('/login');
        }

        foreach ($routes as [$method, $uri, $needed]) {
            foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {
                $this->actingAs($user)->{$method}($uri)->assertForbidden();
            }

            $this->actingAs($this->userWith(array_values(array_diff($all, $needed))))->{$method}($uri)->assertForbidden();
            $this->actingAs($this->userWith(['catalogs.manage', 'enrollments.update', 'enrollments.create']))->{$method}($uri)->assertForbidden();
            $this->assertNotSame(403, $this->actingAs($this->userWith($needed))->{$method}($uri)->getStatusCode(), "$method $uri");
        }
    }

    public function test_the_proposal_list_allows_prepare_or_confirm_and_nothing_else(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $uri = $this->base().'/propuestas';

        $this->get($uri)->assertRedirect('/login');
        $this->actingAs($this->userWith(['academic-results.manage']))->get($uri)->assertForbidden();
        $this->actingAs(User::factory()->create())->get($uri)->assertForbidden();
        $this->actingAs($this->userWith(['enrollment-transition.prepare']))->get($uri)->assertOk();
        $this->actingAs($this->userWith(['enrollment-transition.confirm']))->get($uri)->assertOk();
    }

    // --- Vistas -------------------------------------------------------------------------

    public function test_the_new_pages_have_no_script_and_a_single_active_menu_link(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);
        $withdrawn = Enrollment::factory()->withdrawn()->create(['academic_year_id' => $this->source->id, 'grade_id' => $this->grades['first']->id]);
        $this->closeYear($this->source);
        $b = $this->base();
        $pages = [
            "$b/preparar",
            "$b/preparar?target={$this->target->id}",
            "$b/propuestas",
            "$b/propuestas?vista=sin-propuesta",
            "$b/propuestas/crear?enrollment_id={$withdrawn->id}&target={$this->target->id}",
            "$b/propuestas/{$proposal->id}/editar",
            "$b/reabrir",
        ];

        foreach ($pages as $uri) {
            $html = $this->actingAs($admin)->get($uri)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'lateral-enlace activo'), $uri);
            $this->assertMatchesRegularExpression('/lateral-enlace activo"[^>]*>(?:<span[^>]*><\/span>)Cierre de año/u', $html, $uri);
            $this->assertStringNotContainsString('<script', $html, $uri);
            $this->assertStringContainsString('<!DOCTYPE html>', $html, $uri);
        }

        DB::table('academic_years')->where('id', $this->source->id)->update(['results_closed_at' => null, 'results_closed_by' => null]);
        $html = $this->actingAs($admin)->get("$b/cerrar")->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'lateral-enlace activo'));
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_the_module_pages_link_to_the_new_screens(): void
    {
        $admin = $this->administrator();
        $b = $this->base();

        $this->actingAs($admin)->get('/cierre-de-ano')->assertOk()
            ->assertSee("$b/preparar", false)
            ->assertSee("$b/propuestas", false)
            ->assertSee("$b/cerrar", false);
        $this->actingAs($admin)->get("$b/resumen")->assertOk()
            ->assertSee("$b/preparar", false)
            ->assertSee("$b/propuestas", false);

        $this->closeYear($this->source);
        $this->actingAs($admin)->get('/cierre-de-ano')->assertSee("$b/reabrir", false)->assertDontSee("$b/cerrar", false);
    }

    public function test_the_links_follow_the_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $b = $this->base();

        $this->actingAs($this->userWith(['academic-results.manage']))->get('/cierre-de-ano')
            ->assertOk()->assertDontSee("$b/preparar", false)->assertDontSee("$b/propuestas", false)->assertSee("$b/cerrar", false);
    }

    // --- Base de datos ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        $source = Enrollment::factory()->create();

        return array_merge([
            'source_enrollment_id' => $source->id,
            'student_id' => $source->student_id,
            'target_academic_year_id' => $this->target->id,
            'grade_id' => $this->grades['first']->id,
            'decision' => 'Matricular',
            'status' => 'Propuesta',
            'created_by' => User::factory()->create()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }

    public function test_the_database_checks_reject_invalid_proposals(): void
    {
        $user = User::factory()->create()->id;
        $invalid = [
            'unknown decision' => ['decision' => 'Quizás'],
            'unknown status' => ['status' => 'Pendiente'],
            'enroll without grade' => ['grade_id' => null],
            'confirmed without date' => ['status' => 'Confirmada', 'confirmed_by' => $user],
            'confirmed without author' => ['status' => 'Confirmada', 'confirmed_at' => now()],
        ];

        foreach ($invalid as $label => $overrides) {
            try {
                DB::table('enrollment_proposals')->insert($this->row($overrides));
                $this->fail("Se aceptó: {$label}");
            } catch (QueryException $exception) {
                $this->assertStringContainsString('chk_enrollment_proposals_', $exception->getMessage(), $label);
            }
        }

        $this->assertSame(0, DB::table('enrollment_proposals')->count());
    }

    public function test_the_database_accepts_valid_proposals_without_grade_when_not_enrolling(): void
    {
        DB::table('enrollment_proposals')->insert($this->row(['decision' => 'No continúa', 'grade_id' => null]));
        DB::table('enrollment_proposals')->insert($this->row(['status' => 'Confirmada', 'confirmed_at' => now(), 'confirmed_by' => User::factory()->create()->id]));

        $this->assertSame(2, DB::table('enrollment_proposals')->count());
    }

    public function test_source_and_created_enrollment_are_unique(): void
    {
        $row = $this->row();
        DB::table('enrollment_proposals')->insert($row);

        try {
            DB::table('enrollment_proposals')->insert($row);
            $this->fail('Se aceptó una segunda propuesta para la misma matrícula de origen.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('enrollment_proposals')->count());
        }

        $created = Enrollment::factory()->create();
        DB::table('enrollment_proposals')->where('source_enrollment_id', $row['source_enrollment_id'])->update(['created_enrollment_id' => $created->id]);

        $this->expectException(QueryException::class);
        DB::table('enrollment_proposals')->insert($this->row(['created_enrollment_id' => $created->id]));
    }

    public function test_the_proposal_model_casts_and_relations(): void
    {
        $proposal = $this->proposed($this->grades['first']);

        $this->assertSame(ProposalDecision::Enroll, $proposal->decision);
        $this->assertTrue($proposal->isProposed());
        $this->assertSame($proposal->source_enrollment_id, $proposal->sourceEnrollment->id);
        $this->assertSame($this->target->id, $proposal->targetAcademicYear->id);
        $this->assertSame($this->grades['third']->id, $proposal->grade->id);
    }

    public function test_unknown_or_malformed_year_ids_give_404(): void
    {
        $admin = $this->administrator();

        foreach (['/cierre-de-ano/999999/preparar', '/cierre-de-ano/1abc/propuestas', '/cierre-de-ano/999999/cerrar', '/cierre-de-ano/999999/reabrir'] as $uri) {
            $this->actingAs($admin)->get($uri)->assertNotFound();
        }
    }

    // --- Control de propuesta desactualizada --------------------------------------------

    private function confirmAs(User $user, EnrollmentProposal $proposal): void
    {
        $this->actingAs($user)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()]);
    }

    /**
     * @return list<string>
     */
    private function failureReasons(): array
    {
        return array_column(session('transition_result')['failed'] ?? [], 'reason');
    }

    public function test_a_stale_proposal_fails_when_the_result_changed_to_a_different_grade(): void
    {
        $admin = $this->administrator();
        $source = $this->enroll($this->grades['first'], 'Aprobado');
        $this->prepareAs($admin);
        $proposal = $this->proposalFor($source);
        $this->assertFalse((bool) $proposal->manually_set);

        DB::table('enrollments')->where('id', $source->id)->update(['academic_result' => 'Reprobado']);
        $this->confirmAs($admin, $proposal);

        $this->assertSame(['El resultado de la matrícula de origen cambió; revise la propuesta.'], $this->failureReasons());
        $this->assertTrue($proposal->fresh()->isProposed());
        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
    }

    public function test_an_unchanged_automatic_proposal_still_confirms(): void
    {
        $admin = $this->administrator();
        $approved = $this->enroll($this->grades['first'], 'Aprobado');
        $failed = $this->enroll($this->grades['second'], 'Reprobado');
        $this->prepareAs($admin);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$this->proposalFor($approved)->id, $this->proposalFor($failed)->id], 'enrolled_on' => now()->toDateString()]);

        $this->assertSame([], $this->failureReasons());
        $this->assertSame(2, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
    }

    public function test_a_proposal_fails_when_the_source_lost_its_result_and_was_withdrawn(): void
    {
        $admin = $this->administrator();
        $source = $this->enroll($this->grades['first'], 'Aprobado');
        $this->prepareAs($admin);
        $proposal = $this->proposalFor($source);

        DB::table('enrollments')->where('id', $source->id)->update(['academic_result' => null, 'result_recorded_at' => null, 'result_recorded_by' => null]);
        $this->confirmAs($admin, $proposal);
        $this->assertSame(['La matrícula de origen ya no tiene resultado académico.'], $this->failureReasons());

        DB::table('enrollments')->where('id', $source->id)->update(['status' => 'Retirado', 'withdrawn_on' => '2026-03-01']);
        $this->confirmAs($admin, $proposal);
        $this->assertSame(['La matrícula de origen fue retirada después de preparar la propuesta.'], $this->failureReasons());

        $this->assertTrue($proposal->fresh()->isProposed());
        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
    }

    public function test_an_edited_proposal_with_another_grade_confirms(): void
    {
        $admin = $this->administrator();
        $source = $this->enroll($this->grades['first'], 'Aprobado');
        $this->prepareAs($admin);
        $proposal = $this->proposalFor($source);

        $this->actingAs($admin)->put($this->base()."/propuestas/{$proposal->id}", ['decision' => 'Matricular', 'grade_id' => $this->grades['sixth']->id])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $proposal->fresh()->manually_set);

        DB::table('enrollments')->where('id', $source->id)->update(['academic_result' => 'Reprobado']);
        $this->confirmAs($admin, $proposal);

        $this->assertSame([], $this->failureReasons());
        $this->assertSame($this->grades['sixth']->id, $proposal->fresh()->createdEnrollment->grade_id);
    }

    public function test_manual_proposals_confirm_without_result_and_from_a_withdrawn_origin(): void
    {
        $admin = $this->administrator();
        $pending = $this->enroll($this->grades['first']);
        $withdrawn = Enrollment::factory()->withdrawn()->create(['academic_year_id' => $this->source->id, 'grade_id' => $this->grades['first']->id]);

        foreach ([$pending, $withdrawn] as $enrollment) {
            $this->actingAs($admin)->post($this->base().'/propuestas', ['source_enrollment_id' => $enrollment->id, 'target_academic_year_id' => $this->target->id, 'decision' => 'Matricular', 'grade_id' => $this->grades['sixth']->id])->assertSessionHasNoErrors();
            $this->assertTrue((bool) $this->proposalFor($enrollment)->manually_set);
        }

        $this->confirmAs($admin, $this->proposalFor($pending));
        $this->assertSame([], $this->failureReasons());
        $this->assertNotNull($this->proposalFor($pending)->created_enrollment_id);

        $this->confirmAs($admin, $this->proposalFor($withdrawn));
        $this->assertSame([], $this->failureReasons());
        $returning = $this->proposalFor($withdrawn)->createdEnrollment;
        $this->assertSame($withdrawn->id, $returning->previous_enrollment_id);
        $this->assertSame($this->grades['sixth']->id, $returning->grade_id);
        $this->assertTrue($withdrawn->fresh()->isWithdrawn());
    }

    // --- Inserción de propuestas ---------------------------------------------------------

    public function test_preparing_does_not_hide_database_errors_other_than_duplicates(): void
    {
        $admin = $this->administrator();
        $this->enroll($this->grades['first'], 'Aprobado');
        $ghost = new AcademicYear;
        $ghost->forceFill(['id' => 987654, 'year' => 2040]);

        try {
            app(EnrollmentTransition::class)->prepare($this->source, $ghost, $admin);
            $this->fail('Se esperaba una excepción por la clave foránea.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('foreign key', strtolower($e->getMessage()));
        }

        $this->assertSame(0, EnrollmentProposal::query()->count());
    }

    // --- Interbloqueos -------------------------------------------------------------------

    private function failEnrollmentCreatingWithDeadlock(int $times): \Closure
    {
        $remaining = $times;
        $attempts = 0;

        Enrollment::creating(function () use (&$remaining, &$attempts): void {
            $attempts++;

            if ($remaining-- > 0) {
                $pdo = new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock', 40001);
                $pdo->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

                throw new QueryException('mysql', 'insert into enrollments', [], $pdo);
            }
        });

        return function () use (&$attempts): int {
            return $attempts;
        };
    }

    public function test_a_deadlock_is_retried_and_the_proposal_confirms(): void
    {
        $admin = $this->administrator();
        $proposal = $this->proposed($this->grades['first']);
        $attempts = $this->failEnrollmentCreatingWithDeadlock(2);

        $this->confirmAs($admin, $proposal);

        $this->assertSame(3, $attempts());
        $this->assertSame([], $this->failureReasons());
        $this->assertNotNull($proposal->fresh()->created_enrollment_id);
    }

    public function test_a_persistent_deadlock_counts_the_proposal_as_failed_and_the_batch_continues(): void
    {
        $admin = $this->administrator();
        $first = $this->proposed($this->grades['first']);
        $second = $this->proposed($this->grades['first']);
        $attempts = $this->failEnrollmentCreatingWithDeadlock(3);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$first->id, $second->id], 'enrolled_on' => now()->toDateString()])
            ->assertSessionHas('transition_result');

        $this->assertSame(['Conflicto de concurrencia; intente de nuevo.'], $this->failureReasons());
        $this->assertTrue($first->fresh()->isProposed());
        $this->assertNotNull($second->fresh()->created_enrollment_id);
        $this->assertSame(4, $attempts());
    }

    // --- Paginación del listado ----------------------------------------------------------

    public function test_the_proposal_list_paginates_by_three_hundred_keeping_filters(): void
    {
        $admin = $this->administrator();

        for ($i = 0; $i < 305; $i++) {
            $this->enroll($this->grades['first'], 'Aprobado', ['student_id' => Student::factory()->create(['last_names' => sprintf('Apellido %03d', $i)])->id]);
        }

        $this->prepareAs($admin);
        $this->assertSame(305, EnrollmentProposal::query()->count());
        $url = $this->base().'/propuestas?grade_id='.$this->grades['first']->id.'&status=Propuesta';

        $first = $this->actingAs($admin)->get($url)->assertOk();
        $this->assertSame(300, substr_count($first->getContent(), 'name="proposals[]"'));
        $first->assertSee('Apellido 000')->assertDontSee('Apellido 304')->assertSee('Página 1 de 2')
            ->assertSee('status=Propuesta&amp;page=2', false);

        $second = $this->actingAs($admin)->get($url.'&page=2')->assertOk();
        $this->assertSame(5, substr_count($second->getContent(), 'name="proposals[]"'));
        $second->assertSee('Apellido 304')->assertDontSee('Apellido 000');
    }

    public function test_the_paid_subquery_of_the_previous_balance_is_limited_to_the_students_of_the_page(): void
    {
        $admin = $this->administrator();
        $this->proposed($this->grades['first']);
        DB::enableQueryLog();
        $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->grades['first']->id)->assertOk();
        $sql = collect(DB::getQueryLog())->pluck('query')->first(fn (string $query): bool => str_contains($query, 'from `payments`'));

        $this->assertNotNull($sql);
        $this->assertMatchesRegularExpression('/from `payments`.*`student_id` in/s', $sql);
    }
}
