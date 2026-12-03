<?php

namespace Tests\Feature;

use App\Enums\AcademicResult;
use App\Enums\PaymentMethod;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Section;
use App\Models\User;
use App\Services\AcademicYearClosing;
use App\Services\EnrollmentChargeGenerator;
use App\Services\PaymentRegistrar;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class YearClosingApprovePendingTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private function enroll(AcademicYear $year, Grade $grade, ?Section $section = null, array $attributes = []): Enrollment
    {
        return Enrollment::factory()->create(array_merge([
            'academic_year_id' => $year->id,
            'grade_id' => $grade->id,
            'section_id' => $section?->id,
            'enrolled_on' => '2026-01-10',
        ], $attributes));
    }

    private function withResult(Enrollment $enrollment, string $result, User $by, string $at = '2026-05-05 10:00:00'): Enrollment
    {
        DB::table('enrollments')->where('id', $enrollment->id)->update([
            'academic_result' => $result,
            'result_recorded_at' => $at,
            'result_recorded_by' => $by->id,
        ]);

        return $enrollment->fresh();
    }

    private function closeYear(AcademicYear $year): void
    {
        DB::table('academic_years')->where('id', $year->id)->update([
            'results_closed_at' => now(),
            'results_closed_by' => User::factory()->create()->id,
        ]);
    }

    private function url(AcademicYear $year): string
    {
        return "/cierre-de-ano/{$year->id}/resultados/aprobar-pendientes";
    }

    public function test_it_approves_only_the_pending_ones_of_the_grade_and_section_leaving_the_rest_untouched(): void
    {
        $admin = $this->administrator();
        $other = User::factory()->create();
        $year = AcademicYear::factory()->create();
        $otherYear = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $otherGrade = Grade::factory()->create();
        $sectionA = Section::factory()->create();
        $sectionB = Section::factory()->create();

        $pendingOne = $this->enroll($year, $grade, $sectionA);
        $pendingTwo = $this->enroll($year, $grade, $sectionA);
        $approved = $this->withResult($this->enroll($year, $grade, $sectionA), 'Aprobado', $other, '2026-04-01 08:00:00');
        $failed = $this->withResult($this->enroll($year, $grade, $sectionA), 'Reprobado', $other, '2026-04-02 08:00:00');
        $withdrawn = $this->enroll($year, $grade, $sectionA, ['status' => 'Retirado', 'withdrawn_on' => '2026-02-10', 'withdrawal_reason' => 'Viaje']);
        $otherSection = $this->enroll($year, $grade, $sectionB);
        $noSection = $this->enroll($year, $grade);
        $inOtherGrade = $this->enroll($year, $otherGrade, $sectionA);
        $inOtherYear = $this->enroll($otherYear, $grade, $sectionA);

        $this->actingAs($admin)
            ->post($this->url($year), ['grade_id' => $grade->id, 'section_id' => $sectionA->id, 'confirm' => '1'])
            ->assertRedirect("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}&section_id={$sectionA->id}")
            ->assertSessionHas('status', 'Se marcaron 2 estudiantes como aprobados.');

        foreach ([$pendingOne, $pendingTwo] as $enrollment) {
            $fresh = $enrollment->fresh();
            $this->assertSame(AcademicResult::Approved, $fresh->academic_result);
            $this->assertSame($admin->id, $fresh->result_recorded_by);
            $this->assertNotNull($fresh->result_recorded_at);
            $this->assertNull($fresh->result_notes);
        }

        $this->assertSame(AcademicResult::Approved, $approved->fresh()->academic_result);
        $this->assertSame($other->id, $approved->fresh()->result_recorded_by);
        $this->assertSame('2026-04-01 08:00:00', $approved->fresh()->result_recorded_at->format('Y-m-d H:i:s'));
        $this->assertSame(AcademicResult::Failed, $failed->fresh()->academic_result);
        $this->assertSame($other->id, $failed->fresh()->result_recorded_by);
        $this->assertSame('2026-04-02 08:00:00', $failed->fresh()->result_recorded_at->format('Y-m-d H:i:s'));

        foreach ([$withdrawn, $otherSection, $noSection, $inOtherGrade, $inOtherYear] as $untouched) {
            $this->assertNull($untouched->fresh()->academic_result);
            $this->assertNull($untouched->fresh()->result_recorded_by);
        }
    }

    public function test_without_a_section_it_approves_the_whole_grade(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $section = Section::factory()->create();
        $a = $this->enroll($year, $grade, $section);
        $b = $this->enroll($year, $grade);
        $otherGrade = $this->enroll($year, Grade::factory()->create());

        $this->actingAs($admin)
            ->post($this->url($year), ['grade_id' => $grade->id, 'confirm' => '1'])
            ->assertRedirect("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}")
            ->assertSessionHas('status', 'Se marcaron 2 estudiantes como aprobados.');

        $this->assertSame(AcademicResult::Approved, $a->fresh()->academic_result);
        $this->assertSame(AcademicResult::Approved, $b->fresh()->academic_result);
        $this->assertNull($otherGrade->fresh()->academic_result);
    }

    public function test_without_a_grade_it_approves_the_pending_ones_of_every_grade_of_that_year_only(): void
    {
        $year = AcademicYear::factory()->create();
        $otherYear = AcademicYear::factory()->create();
        $seventh = Grade::factory()->create();
        $eighth = Grade::factory()->create();
        $other = User::factory()->create();
        $pendingSeventh = $this->enroll($year, $seventh);
        $pendingEighth = $this->enroll($year, $eighth);
        $failed = $this->withResult($this->enroll($year, $eighth), 'Reprobado', $other);
        $withdrawn = $this->enroll($year, $seventh, null, ['status' => 'Retirado', 'withdrawn_on' => '2026-02-10', 'withdrawal_reason' => 'Viaje']);
        $otherYearPending = $this->enroll($otherYear, $seventh);

        $this->actingAs($this->administrator())
            ->post($this->url($year), ['confirm' => '1'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Se marcaron 2 estudiantes como aprobados.');

        $this->assertSame('Aprobado', $pendingSeventh->fresh()->academic_result?->value);
        $this->assertSame('Aprobado', $pendingEighth->fresh()->academic_result?->value);
        $this->assertSame('Reprobado', $failed->fresh()->academic_result?->value);
        $this->assertSame($other->id, $failed->fresh()->result_recorded_by);
        $this->assertNull($withdrawn->fresh()->academic_result);
        $this->assertNull($otherYearPending->fresh()->academic_result);
    }

    public function test_it_reports_a_single_student_in_the_singular(): void
    {
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $this->enroll($year, $grade);

        $this->actingAs($this->administrator())
            ->post($this->url($year), ['grade_id' => $grade->id, 'confirm' => '1'])
            ->assertSessionHas('status', 'Se marcó 1 estudiante como aprobado.');
    }

    public function test_without_confirmation_it_fails_and_changes_nothing(): void
    {
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $enrollment = $this->enroll($year, $grade);

        $this->actingAs($this->administrator())
            ->from("/cierre-de-ano/{$year->id}/resultados")
            ->post($this->url($year), ['grade_id' => $grade->id])
            ->assertSessionHasErrors(['confirm' => 'Confirme que desea marcar como aprobados a los pendientes.']);

        $this->assertNull($enrollment->fresh()->academic_result);
    }

    public function test_a_closed_year_fails_and_changes_nothing(): void
    {
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $enrollment = $this->enroll($year, $grade);
        $this->closeYear($year);

        $this->actingAs($this->administrator())
            ->post($this->url($year), ['grade_id' => $grade->id, 'confirm' => '1'])
            ->assertSessionHasErrors(['results' => 'Los resultados de este año están cerrados.']);

        $this->assertNull($enrollment->fresh()->academic_result);
    }

    public function test_the_service_rechecks_the_closed_year_under_lock(): void
    {
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $enrollment = $this->enroll($year, $grade);
        $stale = AcademicYear::query()->find($year->id);
        $this->closeYear($year);

        $this->expectException(ValidationException::class);

        try {
            app(AcademicYearClosing::class)->approvePending($stale, $grade->id, null, User::factory()->create());
        } finally {
            $this->assertNull($enrollment->fresh()->academic_result);
        }
    }

    public function test_a_nonexistent_grade_or_section_is_rejected(): void
    {
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $enrollment = $this->enroll($year, $grade);
        $admin = $this->administrator();

        $this->actingAs($admin)
            ->post($this->url($year), ['grade_id' => 999999, 'confirm' => '1'])
            ->assertSessionHasErrors('grade_id');
        $this->actingAs($admin)
            ->post($this->url($year), ['grade_id' => 'abc', 'confirm' => '1'])
            ->assertSessionHasErrors('grade_id');
        $this->actingAs($admin)
            ->post($this->url($year), ['grade_id' => $grade->id, 'section_id' => 999999, 'confirm' => '1'])
            ->assertSessionHasErrors('section_id');

        $this->assertNull($enrollment->fresh()->academic_result);
    }

    public function test_it_requires_the_permission(): void
    {
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $enrollment = $this->enroll($year, $grade);
        $payload = ['grade_id' => $grade->id, 'confirm' => '1'];

        $this->post($this->url($year), $payload)->assertRedirect('/login');
        $this->actingAs($this->userWith(['catalogs.manage', 'enrollments.update']))->post($this->url($year), $payload)->assertForbidden();
        $this->assertNull($enrollment->fresh()->academic_result);
    }

    public function test_the_page_shows_the_panel_with_the_count_of_the_filter_only_while_the_year_is_open(): void
    {
        $admin = $this->administrator();
        $other = User::factory()->create();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create(['name' => 'Décimo']);
        $section = Section::factory()->create(['name' => 'B']);
        $this->enroll($year, $grade, $section);
        $this->enroll($year, $grade, $section);
        $this->enroll($year, $grade);
        $this->withResult($this->enroll($year, $grade, $section), 'Reprobado', $other);
        $this->enroll($year, $grade, $section, ['status' => 'Retirado', 'withdrawn_on' => '2026-02-10', 'withdrawal_reason' => 'Viaje']);

        $html = $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}&section_id={$section->id}")->assertOk()->getContent();
        $this->assertStringContainsString('Marcar como Aprobado a los 2 estudiantes pendientes de Décimo, sección B', $html);
        $this->assertStringContainsString('Marcar pendientes como aprobados', $html);
        $this->assertStringContainsString('aprobar-pendientes', $html);
        $this->assertStringContainsString('name="confirm"', $html);
        $this->assertStringContainsString('Solo cambia a los que siguen pendientes', $html);

        $html = $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}")->assertOk()->getContent();
        $this->assertStringContainsString('Marcar como Aprobado a los 3 estudiantes pendientes de Décimo', $html);
        $this->assertStringNotContainsString('sección B', $html);

        $html = $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->assertOk()->getContent();
        $this->assertStringContainsString('Marcar como Aprobado a los 3 estudiantes pendientes de todos los grados del año '.$year->year, $html);
        $this->assertStringContainsString('Marcar pendientes como aprobados', $html);
        $this->assertStringNotContainsString('name="grade_id" value', $html);

        $this->closeYear($year);
        $html = $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('Marcar pendientes como aprobados', $html);
        $this->assertStringNotContainsString('No hay estudiantes pendientes en este filtro.', $html);
    }

    public function test_the_page_shows_the_alternative_text_when_nobody_is_pending(): void
    {
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $this->withResult($this->enroll($year, $grade), 'Aprobado', User::factory()->create());

        $html = $this->actingAs($this->administrator())->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}")->assertOk()->getContent();

        $this->assertStringContainsString('No hay estudiantes pendientes en este filtro.', $html);
        $this->assertStringNotContainsString('Marcar pendientes como aprobados', $html);
    }

    public function test_the_page_keeps_one_active_menu_link_and_has_no_script(): void
    {
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $this->enroll($year, $grade);

        $html = $this->actingAs($this->administrator())->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}")->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'lateral-enlace activo'));
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_it_does_not_touch_charges_payments_or_receipts(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        app(EnrollmentChargeGenerator::class)->generate($scenario['enrollment'], $admin);
        $chargeId = $scenario['enrollment']->charges()->orderBy('id')->value('id');
        app(PaymentRegistrar::class)->register($scenario['student'], [$chargeId => '500.00'], PaymentMethod::Cash, null, (string) Str::uuid(), $admin);

        $snapshot = fn () => [
            DB::table('charges')->orderBy('id')->get()->toArray(),
            DB::table('payments')->orderBy('id')->get()->toArray(),
            DB::table('receipts')->orderBy('id')->get()->toArray(),
            DB::table('fees')->orderBy('id')->get()->toArray(),
        ];
        $before = $snapshot();
        $this->assertNotEmpty($before[0]);

        $this->actingAs($admin)
            ->post($this->url($scenario['year']), ['grade_id' => $scenario['enrollment']->grade_id, 'confirm' => '1'])
            ->assertSessionHas('status', 'Se marcó 1 estudiante como aprobado.');

        $this->assertSame(AcademicResult::Approved, $scenario['enrollment']->fresh()->academic_result);
        $this->assertEquals($before, $snapshot());
    }
}
