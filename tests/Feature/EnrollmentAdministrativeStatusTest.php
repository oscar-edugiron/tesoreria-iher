<?php

namespace Tests\Feature;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\EnrollmentTransition;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

/**
 * Estado administrativo derivado de la matrícula (Vigente, Finalizada,
 * Retirada): se calcula, no se guarda.
 */
class EnrollmentAdministrativeStatusTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private Grade $first;

    private Grade $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->second = Grade::factory()->create(['name' => 'Segundo X', 'sort_order' => 2]);
        $this->first = Grade::factory()->create(['name' => 'Primero X', 'sort_order' => 1, 'next_grade_id' => $this->second->id]);
    }

    private function year(int $year): AcademicYear
    {
        return AcademicYear::query()->where('year', $year)->first() ?? AcademicYear::factory()->create(['year' => $year]);
    }

    private function enroll(Student $student, int $year, ?Grade $grade = null, ?string $result = null, array $attributes = []): Enrollment
    {
        $enrollment = Enrollment::factory()->create(array_merge([
            'student_id' => $student->id,
            'academic_year_id' => $this->year($year)->id,
            'grade_id' => ($grade ?? $this->first)->id,
            'enrolled_on' => $year.'-01-10',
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

    /**
     * Filas de la tabla de matrículas de la ficha, en texto plano.
     *
     * @return list<string>
     */
    private function rows(User $user, Student $student): array
    {
        $html = $this->actingAs($user)->get(route('students.show', $student))->assertOk()->getContent();
        $section = substr($html, strpos($html, 'id="matriculas"'));
        $section = substr($section, 0, strpos($section, '</table>'));
        preg_match_all('#<tr>(.*?)</tr>#s', substr($section, strpos($section, '<tbody>')), $matches);

        return array_map(fn (string $row): string => trim(preg_replace('/\s+/u', ' ', strip_tags($row))), $matches[1]);
    }

    private function resultsUrl(AcademicYear $year): string
    {
        return "/cierre-de-ano/{$year->id}/resultados";
    }

    public function test_an_approved_and_promoted_student_shows_finished_and_current_rows(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $source = $this->enroll($student, 2020);
        $target = $this->year(2021);

        $this->actingAs($admin)->put($this->resultsUrl($source->academicYear), $this->resultsPayload([$source->id => ['result' => 'Aprobado']]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/preparar", ['target_academic_year_id' => $target->id])->assertSessionHasNoErrors();
        $proposalId = DB::table('enrollment_proposals')->where('source_enrollment_id', $source->id)->value('id');
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/propuestas/confirmar", ['proposals' => [$proposalId], 'enrolled_on' => '2021-01-15'])->assertSessionHasNoErrors();

        $rows = $this->rows($admin, $student);

        $this->assertCount(2, $rows);
        $this->assertStringContainsString('2021 Segundo X', $rows[0]);
        $this->assertStringContainsString('Vigente Pendiente', $rows[0]);
        $this->assertStringContainsString('2020 Primero X', $rows[1]);
        $this->assertStringContainsString('Finalizada Aprobado', $rows[1]);
    }

    public function test_a_failed_student_who_repeats_shows_finished_failed_and_current_in_the_same_grade(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $source = $this->enroll($student, 2020);
        $target = $this->year(2021);

        $this->actingAs($admin)->put($this->resultsUrl($source->academicYear), $this->resultsPayload([$source->id => ['result' => 'Reprobado']]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/preparar", ['target_academic_year_id' => $target->id])->assertSessionHasNoErrors();
        $proposalId = DB::table('enrollment_proposals')->where('source_enrollment_id', $source->id)->value('id');
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/propuestas/confirmar", ['proposals' => [$proposalId], 'enrolled_on' => '2021-01-15'])->assertSessionHasNoErrors();

        $rows = $this->rows($admin, $student);

        $this->assertCount(2, $rows);
        $this->assertStringContainsString('2021 Primero X', $rows[0]);
        $this->assertStringContainsString('Vigente Pendiente', $rows[0]);
        $this->assertStringContainsString('2020 Primero X', $rows[1]);
        $this->assertStringContainsString('Finalizada Reprobado', $rows[1]);
    }

    public function test_a_withdrawn_enrollment_shows_withdrawn_with_a_dash_and_can_reenter_but_not_withdraw(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $this->enroll($student, 2020, null, null, ['status' => EnrollmentStatus::Withdrawn, 'withdrawn_on' => '2020-03-01', 'withdrawal_reason' => 'Cambio de ciudad']);

        $rows = $this->rows($admin, $student);

        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Retirada', $rows[0]);
        $this->assertStringContainsString('Retiro: 01/03/2020 Motivo: Cambio de ciudad —', $rows[0]);
        $this->assertStringNotContainsString('Pendiente', $rows[0]);
        $this->assertStringContainsString('Reingresar', $rows[0]);
        $this->assertStringNotContainsString('Retirar', $rows[0]);
    }

    public function test_a_pending_enrollment_is_current_and_pending_with_withdraw_action(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $this->enroll($student, 2020);

        $rows = $this->rows($admin, $student);

        $this->assertStringContainsString('Vigente Pendiente', $rows[0]);
        $this->assertStringContainsString('Retirar', $rows[0]);
        $this->assertStringNotContainsString('Reingresar', $rows[0]);
        $this->assertStringContainsString('Generar cargos', $rows[0]);
    }

    public function test_a_finished_enrollment_has_no_withdraw_action_but_keeps_correct_and_generate_charges(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $this->enroll($student, 2020, null, 'Aprobado');

        $rows = $this->rows($admin, $student);

        $this->assertStringNotContainsString('Retirar', $rows[0]);
        $this->assertStringNotContainsString('Reingresar', $rows[0]);
        $this->assertStringContainsString('Corregir', $rows[0]);
        $this->assertStringContainsString('Generar cargos', $rows[0]);
    }

    public function test_each_historical_enrollment_shows_its_own_status_not_the_most_recent_rule(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $this->enroll($student, 2018);
        $this->enroll($student, 2019, null, 'Aprobado');
        $this->enroll($student, 2020, null, 'Reprobado');
        $this->enroll($student, 2021);

        $rows = $this->rows($admin, $student);

        $this->assertCount(4, $rows);
        $this->assertStringContainsString('2021', $rows[0]);
        $this->assertStringContainsString('Vigente Pendiente', $rows[0]);
        $this->assertStringContainsString('2020', $rows[1]);
        $this->assertStringContainsString('Finalizada Reprobado', $rows[1]);
        $this->assertStringContainsString('2019', $rows[2]);
        $this->assertStringContainsString('Finalizada Aprobado', $rows[2]);
        $this->assertStringContainsString('2018', $rows[3]);
        $this->assertStringContainsString('Vigente Pendiente', $rows[3]);
    }

    public function test_a_career_change_shows_each_rows_own_career(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $old = Career::factory()->create(['name' => 'Carrera Vieja']);
        $new = Career::factory()->create(['name' => 'Carrera Nueva']);
        $this->enroll($student, 2020, null, 'Aprobado', ['career_id' => $old->id]);
        $this->enroll($student, 2021, null, null, ['career_id' => $new->id]);

        $rows = $this->rows($admin, $student);

        $this->assertStringContainsString('Carrera Nueva', $rows[0]);
        $this->assertStringNotContainsString('Carrera Vieja', $rows[0]);
        $this->assertStringContainsString('Carrera Vieja', $rows[1]);
        $this->assertStringNotContainsString('Carrera Nueva', $rows[1]);
    }

    public function test_confirming_twice_does_not_create_another_enrollment_and_the_sheet_shows_two_rows(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $source = $this->enroll($student, 2020, null, 'Aprobado');
        $target = $this->year(2021);

        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/preparar", ['target_academic_year_id' => $target->id])->assertSessionHasNoErrors();
        $proposalId = DB::table('enrollment_proposals')->where('source_enrollment_id', $source->id)->value('id');
        $payload = ['proposals' => [$proposalId], 'enrolled_on' => '2021-01-15'];
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/propuestas/confirmar", $payload)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/propuestas/confirmar", $payload)->assertSessionHasNoErrors();

        $this->assertSame(2, Enrollment::query()->where('student_id', $student->id)->count());
        $this->assertCount(2, $this->rows($admin, $student));
    }

    public function test_removing_a_result_of_an_open_year_returns_the_enrollment_to_current(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $enrollment = $this->enroll($student, 2020, null, 'Aprobado');

        $this->assertStringContainsString('Finalizada Aprobado', $this->rows($admin, $student)[0]);

        $this->actingAs($admin)->put($this->resultsUrl($enrollment->academicYear), $this->resultsPayload([$enrollment->id => ['result' => '', 'notes' => '']]))->assertSessionHasNoErrors();

        $this->assertNull($enrollment->fresh()->academic_result);
        $rows = $this->rows($admin, $student);
        $this->assertStringContainsString('Vigente Pendiente', $rows[0]);
        $this->assertStringContainsString('Retirar', $rows[0]);
    }

    public function test_charges_payments_and_receipts_are_identical_after_recording_results_and_promoting(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $source = $this->enroll($student, 2020);
        $charge = Charge::factory()->create(['enrollment_id' => $source->id, 'amount' => '300.00']);
        Receipt::factory()->paying([[$charge, '120.00']])->create();
        $target = $this->year(2021);

        $snapshot = fn (): array => [
            Charge::query()->count(), Charge::query()->sum('amount'),
            Payment::query()->count(), Payment::query()->sum('amount'),
            Receipt::query()->count(), Receipt::query()->sum('total'),
        ];
        $before = $snapshot();

        $this->actingAs($admin)->put($this->resultsUrl($source->academicYear), $this->resultsPayload([$source->id => ['result' => 'Aprobado']]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/preparar", ['target_academic_year_id' => $target->id])->assertSessionHasNoErrors();
        $proposalId = DB::table('enrollment_proposals')->where('source_enrollment_id', $source->id)->value('id');
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/propuestas/confirmar", ['proposals' => [$proposalId], 'enrolled_on' => '2021-01-15'])->assertSessionHasNoErrors();

        $this->assertSame(1, Charge::query()->count());
        $this->assertEquals($before, $snapshot());
    }

    public function test_the_list_marks_as_enrolled_only_students_with_a_current_enrollment(): void
    {
        $admin = $this->administrator();
        $finished = Student::factory()->create(['last_names' => 'Aaa Finalizado']);
        $current = Student::factory()->create(['last_names' => 'Bbb Vigente']);
        $this->enroll($finished, 2020, null, 'Aprobado');
        $this->enroll($current, 2020, null, 'Aprobado');
        $this->enroll($current, 2021);

        $response = $this->actingAs($admin)->get(route('students.index'))->assertOk();
        $flags = $response->viewData('students')->getCollection()->pluck('has_active_enrollment', 'id');

        $this->assertFalse((bool) $flags[$finished->id]);
        $this->assertTrue((bool) $flags[$current->id]);
        $this->assertSame(1, $response->viewData('statistics')['enrolled']);
        $this->assertSame(1, $response->viewData('statistics')['withoutEnrollment']);
    }

    public function test_the_model_derives_its_administrative_state(): void
    {
        $student = Student::factory()->create();
        $current = $this->enroll($student, 2018);
        $approved = $this->enroll($student, 2019, null, 'Aprobado');
        $failed = $this->enroll($student, 2020, null, 'Reprobado');
        $withdrawn = $this->enroll($student, 2021, null, null, ['status' => EnrollmentStatus::Withdrawn, 'withdrawn_on' => '2021-02-01', 'withdrawal_reason' => 'x']);

        $this->assertTrue($current->isCurrent());
        $this->assertFalse($current->isFinished());
        $this->assertSame('Vigente', $current->administrativeStatusLabel());

        $this->assertTrue($approved->isFinished());
        $this->assertFalse($approved->isCurrent());
        $this->assertSame('Finalizada', $approved->administrativeStatusLabel());
        $this->assertTrue($failed->isFinished());
        $this->assertSame(AcademicResult::Failed, $failed->academic_result);

        $this->assertFalse($withdrawn->isCurrent());
        $this->assertFalse($withdrawn->isFinished());
        $this->assertSame('Retirada', $withdrawn->administrativeStatusLabel());
        $this->assertTrue($withdrawn->isWithdrawn());
        $this->assertTrue($approved->isEnrolled());
    }

    public function test_the_current_scope_returns_only_enrolled_without_result(): void
    {
        $student = Student::factory()->create();
        $current = $this->enroll($student, 2018);
        $this->enroll($student, 2019, null, 'Aprobado');
        $this->enroll($student, 2020, null, 'Reprobado');
        $this->enroll($student, 2021, null, null, ['status' => EnrollmentStatus::Withdrawn, 'withdrawn_on' => '2021-02-01', 'withdrawal_reason' => 'x']);

        $this->assertSame([$current->id], Enrollment::query()->current()->pluck('id')->all());
    }

    public function test_the_sheet_has_no_scripts_and_a_single_active_menu_link(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $this->enroll($student, 2020, null, 'Aprobado');

        $html = $this->actingAs($admin)->get(route('students.show', $student))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
    }

    public function test_confirming_with_a_date_outside_the_target_year_warns_without_blocking(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $source = $this->enroll($student, 2020, null, 'Aprobado');
        $target = $this->year(2021);

        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/preparar", ['target_academic_year_id' => $target->id])->assertSessionHasNoErrors();
        $proposalId = DB::table('enrollment_proposals')->where('source_enrollment_id', $source->id)->value('id');

        $response = $this->actingAs($admin)->followingRedirects()
            ->post("/cierre-de-ano/{$source->academic_year_id}/propuestas/confirmar", ['proposals' => [$proposalId], 'enrolled_on' => '2020-12-15']);

        $response->assertOk()->assertSee('1 matrículas creadas')->assertSee('La fecha de matrícula 15/12/2020 no está dentro del año académico 2021.');
        $this->assertStringContainsString('class="aviso"', $response->getContent());
        $this->assertSame(1, Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $target->id)->count());
    }

    public function test_confirming_with_a_date_inside_the_target_year_does_not_warn(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $source = $this->enroll($student, 2020, null, 'Aprobado');
        $target = $this->year(2021);

        $result = null;
        $this->actingAs($admin)->post("/cierre-de-ano/{$source->academic_year_id}/preparar", ['target_academic_year_id' => $target->id])->assertSessionHasNoErrors();
        $proposalId = DB::table('enrollment_proposals')->where('source_enrollment_id', $source->id)->value('id');
        $result = app(EnrollmentTransition::class)->confirm([$proposalId], '2021-02-01', $admin);

        $this->assertSame([], $result['warnings']);
        $this->assertSame(1, $result['created']);
    }
}
