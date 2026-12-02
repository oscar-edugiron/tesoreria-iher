<?php

namespace Tests\Feature;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentMethod;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\AcademicYearClosing;
use App\Services\EnrollmentChargeGenerator;
use App\Services\PaymentRegistrar;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class YearClosingResultsTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private function enroll(AcademicYear $year, Grade $grade, array $attributes = []): Enrollment
    {
        return Enrollment::factory()->create(array_merge([
            'academic_year_id' => $year->id,
            'grade_id' => $grade->id,
            'enrolled_on' => '2026-01-10',
        ], $attributes));
    }

    private function withResult(Enrollment $enrollment, string $result, ?User $by = null, ?string $notes = null): Enrollment
    {
        DB::table('enrollments')->where('id', $enrollment->id)->update([
            'academic_result' => $result,
            'result_recorded_at' => now(),
            'result_recorded_by' => ($by ?? User::factory()->create())->id,
            'result_notes' => $notes,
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

    // --- Migraciones y restricciones ------------------------------------------------

    public function test_an_invalid_academic_result_is_rejected_by_the_database(): void
    {
        $enrollment = Enrollment::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('enrollments')->where('id', $enrollment->id)->update([
            'academic_result' => 'Excelente',
            'result_recorded_at' => now(),
            'result_recorded_by' => User::factory()->create()->id,
        ]);
    }

    public function test_a_result_without_author_or_date_is_rejected_by_the_database(): void
    {
        $enrollment = Enrollment::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('enrollments')->where('id', $enrollment->id)->update(['academic_result' => 'Aprobado']);
    }

    public function test_a_result_without_date_is_rejected_by_the_database(): void
    {
        $enrollment = Enrollment::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('enrollments')->where('id', $enrollment->id)->update([
            'academic_result' => 'Reprobado',
            'result_recorded_by' => User::factory()->create()->id,
        ]);
    }

    public function test_a_withdrawn_enrollment_cannot_have_a_result_in_the_database(): void
    {
        $enrollment = Enrollment::factory()->withdrawn()->create();

        $this->expectException(QueryException::class);

        DB::table('enrollments')->where('id', $enrollment->id)->update([
            'academic_result' => 'Aprobado',
            'result_recorded_at' => now(),
            'result_recorded_by' => User::factory()->create()->id,
        ]);
    }

    public function test_an_enrollment_with_a_result_cannot_be_withdrawn_in_the_database(): void
    {
        $enrollment = $this->withResult(Enrollment::factory()->create(['enrolled_on' => '2026-01-10']), 'Aprobado');

        $this->expectException(QueryException::class);

        DB::table('enrollments')->where('id', $enrollment->id)->update([
            'status' => 'Retirado',
            'withdrawn_on' => '2026-03-01',
        ]);
    }

    public function test_previous_enrollment_is_unique_and_must_exist(): void
    {
        $previous = Enrollment::factory()->create();
        Enrollment::factory()->create(['previous_enrollment_id' => $previous->id]);

        $this->expectException(QueryException::class);

        Enrollment::factory()->create(['previous_enrollment_id' => $previous->id]);
    }

    public function test_previous_enrollment_must_reference_an_existing_enrollment(): void
    {
        $this->expectException(QueryException::class);

        Enrollment::factory()->create(['previous_enrollment_id' => 999999]);
    }

    public function test_valid_results_are_accepted_and_cast_to_the_enum(): void
    {
        $approved = $this->withResult(Enrollment::factory()->create(), 'Aprobado');
        $failed = $this->withResult(Enrollment::factory()->create(), 'Reprobado');

        $this->assertSame(AcademicResult::Approved, $approved->academic_result);
        $this->assertSame(AcademicResult::Failed, $failed->academic_result);
        $this->assertSame('Aprobado', AcademicResult::Approved->value);
        $this->assertSame('Reprobado', AcademicResult::Failed->value);
        $this->assertNotNull($approved->resultRecorder);
    }

    public function test_the_year_closing_columns_exist_and_default_to_open(): void
    {
        $year = AcademicYear::factory()->create();

        $row = DB::table('academic_years')->where('id', $year->id)->first();

        $this->assertNull($row->results_closed_at);
        $this->assertNull($row->results_closed_by);
        $this->assertNull($row->results_reopened_at);
        $this->assertNull($row->results_reopened_by);
        $this->assertNull($row->results_reopen_reason);
    }

    public function test_is_graduated_requires_an_approved_result_in_a_final_grade(): void
    {
        $final = Grade::factory()->create(['is_final' => true]);
        $other = Grade::factory()->create();

        $this->assertTrue($this->withResult(Enrollment::factory()->create(['grade_id' => $final->id]), 'Aprobado')->isGraduated());
        $this->assertFalse($this->withResult(Enrollment::factory()->create(['grade_id' => $final->id]), 'Reprobado')->isGraduated());
        $this->assertFalse($this->withResult(Enrollment::factory()->create(['grade_id' => $other->id]), 'Aprobado')->isGraduated());
        $this->assertFalse(Enrollment::factory()->create(['grade_id' => $final->id])->isGraduated());
    }

    // --- Permisos --------------------------------------------------------------------

    public function test_every_new_route_requires_the_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $year = AcademicYear::factory()->create();
        $routes = [
            ['get', '/cierre-de-ano'],
            ['get', "/cierre-de-ano/{$year->id}/resultados"],
            ['put', "/cierre-de-ano/{$year->id}/resultados"],
            ['get', "/cierre-de-ano/{$year->id}/resumen"],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->{$method}($uri)->assertRedirect('/login');
        }

        foreach ($routes as [$method, $uri]) {
            foreach (['Directora', 'Cajero'] as $role) {
                $this->actingAs(User::factory()->create()->assignRole($role))->{$method}($uri)->assertForbidden();
            }

            $this->actingAs($this->userWith(['catalogs.manage', 'enrollments.update']))->{$method}($uri)->assertForbidden();
        }

        $this->actingAs($this->userWith(['academic-results.manage']))->get('/cierre-de-ano')->assertOk();
    }

    public function test_the_new_permissions_belong_only_to_the_administrator(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('Administrador');

        foreach (['academic-results.manage', 'enrollment-transition.prepare', 'enrollment-transition.confirm'] as $permission) {
            $this->assertTrue($admin->can($permission));
            $this->assertFalse(User::factory()->create()->assignRole('Directora')->can($permission));
            $this->assertFalse(User::factory()->create()->assignRole('Cajero')->can($permission));
        }
    }

    public function test_the_menu_link_appears_only_with_the_permission(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->get('/panel')->assertSee('Cierre de año')->assertSee(route('year-closing.index'), false);
        $this->actingAs($admin)->get('/catalogs')->assertSee('Cierre de año');

        $director = User::factory()->create()->assignRole('Directora');
        $this->actingAs($director)->get('/panel')->assertOk()->assertDontSee('Cierre de año');
    }

    public function test_only_one_menu_link_is_active_on_each_new_page_and_there_is_no_script(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();

        foreach (['/cierre-de-ano', "/cierre-de-ano/{$year->id}/resultados", "/cierre-de-ano/{$year->id}/resumen"] as $uri) {
            $html = $this->actingAs($admin)->get($uri)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'lateral-enlace activo'), $uri);
            $this->assertMatchesRegularExpression('/lateral-enlace activo"[^>]*>(?:<span[^>]*><\/span>)Cierre de año/u', $html, $uri);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringContainsString('<!DOCTYPE html>', $html);
        }
    }

    public function test_the_existing_menus_keep_a_single_active_link_and_show_the_new_one(): void
    {
        $admin = $this->administrator();

        foreach (['/panel', '/catalogs', '/catalogs/grades', '/students', '/receipts', '/reportes', '/fees', '/academic-years'] as $uri) {
            $html = $this->actingAs($admin)->get($uri)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'lateral-enlace activo'), $uri);
            $this->assertStringContainsString('Cierre de año', $html, $uri);
        }
    }

    // --- Inicio del módulo -------------------------------------------------------------

    public function test_the_index_lists_the_years_with_their_summary_and_state(): void
    {
        $admin = $this->administrator();
        $open = AcademicYear::factory()->create(['year' => 2026]);
        $closed = AcademicYear::factory()->create(['year' => 2025]);
        $grade = Grade::factory()->create();
        $this->enroll($open, $grade);
        $this->withResult($this->enroll($open, $grade), 'Aprobado');
        $this->enroll($closed, $grade);
        $this->closeYear($closed);

        $this->actingAs($admin)->get('/cierre-de-ano')->assertOk()
            ->assertSee('2026')->assertSee('2025')
            ->assertSee('Abiertos')->assertSee('Cerrados')
            ->assertSee(route('year-closing.results', $open), false)
            ->assertSee(route('year-closing.summary', $open), false);
    }

    public function test_the_index_shows_an_empty_message_without_years(): void
    {
        $this->actingAs($this->administrator())->get('/cierre-de-ano')->assertOk()->assertSee('No hay años académicos registrados.');
    }

    // --- Registro de resultados --------------------------------------------------------

    public function test_the_results_page_lists_the_enrollments_with_controls_only_for_enrolled_ones(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create(['name' => 'Primero']);
        $section = Section::factory()->create(['name' => 'Sección A']);
        $enrolled = $this->enroll($year, $grade, ['section_id' => $section->id]);
        $withdrawn = $this->enroll($year, $grade, ['status' => EnrollmentStatus::Withdrawn, 'withdrawn_on' => '2026-03-01']);
        $otherYear = $this->enroll(AcademicYear::factory()->create(), $grade);

        $html = $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->assertOk()
            ->assertSee($enrolled->student->last_names)
            ->assertSee($enrolled->student->dni)
            ->assertSee('Primero')
            ->assertSee('Sección A')
            ->assertSee('Guardar resultados')
            ->assertSee("name=\"results[{$enrolled->id}][result]\"", false)
            ->assertSee("name=\"results[{$enrolled->id}][notes]\"", false)
            ->assertDontSee("results[{$withdrawn->id}]", false)
            ->assertSee('Retirado')
            ->assertDontSee($otherYear->student->dni)
            ->getContent();

        $this->assertStringContainsString('<option value="">Pendiente</option>', $html);
        $this->assertStringContainsString('Aprobado', $html);
        $this->assertStringContainsString('Reprobado', $html);
    }

    public function test_it_saves_approved_failed_and_pending_with_author_and_date(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $a = $this->enroll($year, $grade);
        $b = $this->enroll($year, $grade);
        $c = $this->enroll($year, $grade);

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([
            $a->id => ['result' => 'Aprobado', 'notes' => 'Materias pendientes'],
            $b->id => ['result' => 'Reprobado', 'notes' => ''],
            $c->id => ['result' => '', 'notes' => ''],
        ]))->assertRedirect()->assertSessionHas('status', 'Se guardaron 2 resultados.');

        $a = $a->fresh();
        $this->assertSame(AcademicResult::Approved, $a->academic_result);
        $this->assertSame('Materias pendientes', $a->result_notes);
        $this->assertSame($admin->id, $a->result_recorded_by);
        $this->assertNotNull($a->result_recorded_at);
        $this->assertSame(AcademicResult::Failed, $b->fresh()->academic_result);
        $this->assertNull($b->fresh()->result_notes);
        $this->assertNull($c->fresh()->academic_result);
        $this->assertNull($c->fresh()->result_recorded_by);
    }

    public function test_it_reports_a_single_result_in_the_singular(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $a = $this->enroll($year, Grade::factory()->create());

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([$a->id => ['result' => 'Aprobado']]))
            ->assertSessionHas('status', 'Se guardó 1 resultado.');
    }

    public function test_going_back_to_pending_clears_the_result_author_date_and_notes(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $a = $this->withResult($this->enroll($year, Grade::factory()->create()), 'Aprobado', null, 'Con materias');

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([$a->id => ['result' => '', 'notes' => '']]))
            ->assertSessionHas('status', 'Se guardó 1 resultado.');

        $a = $a->fresh();
        $this->assertNull($a->academic_result);
        $this->assertNull($a->result_recorded_at);
        $this->assertNull($a->result_recorded_by);
        $this->assertNull($a->result_notes);
    }

    public function test_only_changed_enrollments_are_updated(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $original = User::factory()->create();
        $unchanged = $this->withResult($this->enroll($year, $grade), 'Aprobado', $original, 'Nota');
        $untouchedPending = $this->enroll($year, $grade);
        $changed = $this->withResult($this->enroll($year, $grade), 'Aprobado', $original);
        $recordedAt = $unchanged->result_recorded_at;

        $this->travel(2)->hours();

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([
            $unchanged->id => ['result' => 'Aprobado', 'notes' => 'Nota'],
            $untouchedPending->id => ['result' => '', 'notes' => ''],
            $changed->id => ['result' => 'Reprobado', 'notes' => ''],
        ]))->assertSessionHas('status', 'Se guardó 1 resultado.');

        $this->assertSame($original->id, $unchanged->fresh()->result_recorded_by);
        $this->assertEquals($recordedAt, $unchanged->fresh()->result_recorded_at);
        $this->assertSame($admin->id, $changed->fresh()->result_recorded_by);
        $this->assertSame(AcademicResult::Failed, $changed->fresh()->academic_result);
    }

    public function test_a_note_can_be_corrected_while_keeping_the_result(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $a = $this->withResult($this->enroll($year, Grade::factory()->create()), 'Reprobado', null, 'Antes');

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([$a->id => ['result' => 'Reprobado', 'notes' => 'Después']]))
            ->assertSessionHas('status', 'Se guardó 1 resultado.');

        $this->assertSame('Después', $a->fresh()->result_notes);
        $this->assertSame($admin->id, $a->fresh()->result_recorded_by);
    }

    public function test_it_rejects_ids_from_another_year_withdrawn_or_nonexistent_enrollments_without_saving_anything(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $valid = $this->enroll($year, $grade);
        $foreign = $this->enroll(AcademicYear::factory()->create(), $grade);
        $withdrawn = $this->enroll($year, $grade, ['status' => EnrollmentStatus::Withdrawn, 'withdrawn_on' => '2026-03-01']);

        foreach ([$foreign->id, $withdrawn->id, 999999] as $badId) {
            $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([
                $valid->id => ['result' => 'Aprobado'],
                $badId => ['result' => 'Aprobado'],
            ]))->assertSessionHasErrors('results');
        }

        $this->assertNull($valid->fresh()->academic_result);
        $this->assertNull($foreign->fresh()->academic_result);
        $this->assertNull($withdrawn->fresh()->academic_result);
    }

    public function test_it_rejects_invalid_results_and_long_notes(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $a = $this->enroll($year, Grade::factory()->create());

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([$a->id => ['result' => 'Excelente']]))
            ->assertSessionHasErrors("results.{$a->id}.result");
        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([$a->id => ['result' => 'Aprobado', 'notes' => str_repeat('a', 256)]]))
            ->assertSessionHasErrors("results.{$a->id}.notes");
        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", [])
            ->assertSessionHasErrors('results');
        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", ['results' => 'x'])
            ->assertSessionHasErrors('results');

        $this->assertNull($a->fresh()->academic_result);
    }

    public function test_a_note_without_a_result_gives_a_clear_error_and_saves_nothing(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $a = $this->enroll($year, $grade);
        $b = $this->enroll($year, $grade);

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([
            $a->id => ['result' => 'Aprobado'],
            $b->id => ['result' => '', 'notes' => 'Sin resultado'],
        ]))->assertSessionHasErrors("results.{$b->id}.notes");

        $this->assertStringContainsString('resultado', session('errors')->first("results.{$b->id}.notes"));
        $this->assertNull($a->fresh()->academic_result);
        $this->assertNull($b->fresh()->result_notes);
    }

    public function test_a_closed_year_rejects_changes_and_shows_the_notice_without_controls(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $a = $this->enroll($year, Grade::factory()->create());
        $this->closeYear($year);

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", $this->resultsPayload([$a->id => ['result' => 'Aprobado']]))
            ->assertSessionHasErrors(['results' => 'Los resultados de este año están cerrados.']);
        $this->assertNull($a->fresh()->academic_result);

        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->assertOk()
            ->assertSee('Los resultados de este año están cerrados.')
            ->assertDontSee('Guardar resultados')
            ->assertDontSee('name="results[', false)
            ->assertSee($a->student->last_names);
    }

    public function test_the_results_page_filters_by_grade_and_section(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $first = Grade::factory()->create(['name' => 'Grado Uno']);
        $second = Grade::factory()->create(['name' => 'Grado Dos']);
        $sectionA = Section::factory()->create(['name' => 'A']);
        $sectionB = Section::factory()->create(['name' => 'B']);
        $inFirstA = $this->enroll($year, $first, ['section_id' => $sectionA->id]);
        $inFirstB = $this->enroll($year, $first, ['section_id' => $sectionB->id]);
        $inSecondA = $this->enroll($year, $second, ['section_id' => $sectionA->id]);

        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->assertOk()
            ->assertSee($inFirstA->student->dni)->assertSee($inFirstB->student->dni)->assertSee($inSecondA->student->dni);

        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$first->id}")->assertOk()
            ->assertSee($inFirstA->student->dni)->assertSee($inFirstB->student->dni)->assertDontSee($inSecondA->student->dni);

        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$first->id}&section_id={$sectionA->id}")->assertOk()
            ->assertSee($inFirstA->student->dni)->assertDontSee($inFirstB->student->dni)->assertDontSee($inSecondA->student->dni);

        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados?grade_id=abc&section_id=zz")->assertOk()
            ->assertSee($inSecondA->student->dni);
    }

    public function test_the_results_are_ordered_by_grade_section_and_last_name(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $late = Grade::factory()->create(['sort_order' => 2]);
        $early = Grade::factory()->create(['sort_order' => 1]);
        $sectionB = Section::factory()->create(['name' => 'B']);
        $sectionA = Section::factory()->create(['name' => 'A']);
        $make = fn (Grade $grade, Section $section, string $last) => $this->enroll($year, $grade, [
            'section_id' => $section->id,
            'student_id' => Student::factory()->create(['last_names' => $last])->id,
        ]);
        $make($late, $sectionA, 'Zeta Uno');
        $make($early, $sectionB, 'Alfa Dos');
        $make($early, $sectionA, 'Beta Tres');
        $make($early, $sectionA, 'Alba Cuatro');

        $html = $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->getContent();

        $this->assertMatchesRegularExpression('/Alba Cuatro.*Beta Tres.*Alfa Dos.*Zeta Uno/s', $html);
    }

    public function test_the_results_page_does_not_run_a_query_per_student(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $this->enroll($year, $grade, ['section_id' => Section::factory()->create()->id]);

        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->assertOk();

        DB::enableQueryLog();
        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(1, 8) as $_) {
            $this->enroll($year, $grade, ['section_id' => Section::factory()->create()->id]);
        }

        DB::flushQueryLog();
        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }

    public function test_saving_results_does_not_touch_charges_payments_or_receipts(): void
    {
        $admin = $this->administrator();
        $scenario = $this->billingScenario();
        app(EnrollmentChargeGenerator::class)->generate($scenario['enrollment'], $admin);
        $chargeIds = $scenario['enrollment']->charges()->orderBy('id')->pluck('id')->take(2)->all();
        app(PaymentRegistrar::class)->register(
            $scenario['student'],
            [$chargeIds[0] => '500.00'],
            PaymentMethod::Cash,
            null,
            (string) Str::uuid(),
            $admin,
        );

        $snapshot = fn () => [
            DB::table('charges')->orderBy('id')->get()->toArray(),
            DB::table('payments')->orderBy('id')->get()->toArray(),
            DB::table('receipts')->orderBy('id')->get()->toArray(),
            DB::table('fees')->orderBy('id')->get()->toArray(),
        ];
        $before = $snapshot();
        $this->assertNotEmpty($before[0]);
        $this->assertCount(1, $before[1]);

        $this->actingAs($admin)->put("/cierre-de-ano/{$scenario['year']->id}/resultados", $this->resultsPayload([
            $scenario['enrollment']->id => ['result' => 'Reprobado', 'notes' => 'Debe materias'],
        ]))->assertSessionHas('status');
        $this->actingAs($admin)->put("/cierre-de-ano/{$scenario['year']->id}/resultados", $this->resultsPayload([
            $scenario['enrollment']->id => ['result' => '', 'notes' => ''],
        ]))->assertSessionHas('status');

        $this->assertEquals($before, $snapshot());
        $this->assertSame(0, DB::table('charges')->where('voided_at', '!=', null)->count());
    }

    // --- Retiro -------------------------------------------------------------------------

    public function test_withdrawing_an_enrollment_with_a_result_is_rejected_with_a_clear_message(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->withResult(Enrollment::factory()->create(['enrolled_on' => '2026-01-10']), 'Aprobado');

        $this->actingAs($admin)->patch("/enrollments/{$enrollment->id}/withdraw", ['withdrawn_on' => '2026-03-01', 'withdrawal_reason' => 'Viaje'])
            ->assertSessionHasErrors(['enrollment' => 'Quite primero el resultado académico de esta matrícula.']);

        $this->assertTrue($enrollment->fresh()->isEnrolled());
        $this->assertSame(AcademicResult::Approved, $enrollment->fresh()->academic_result);
    }

    public function test_withdrawing_an_enrollment_without_a_result_works_as_before(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create(['enrolled_on' => '2026-01-10']);

        $this->actingAs($admin)->patch("/enrollments/{$enrollment->id}/withdraw", ['withdrawn_on' => '2026-03-01', 'withdrawal_reason' => 'Viaje'])
            ->assertRedirect(route('students.show', $enrollment->student_id))
            ->assertSessionHas('status', 'Retiro registrado correctamente.');

        $this->assertTrue($enrollment->fresh()->isWithdrawn());
    }

    // --- Resumen ------------------------------------------------------------------------

    public function test_the_summary_counts_a_known_scenario_in_total_and_by_grade(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create(['year' => 2026]);
        $final = Grade::factory()->create(['name' => 'Último', 'sort_order' => 3, 'is_final' => true]);
        $second = Grade::factory()->create(['name' => 'Segundo', 'sort_order' => 2, 'next_grade_id' => $final->id]);
        $first = Grade::factory()->create(['name' => 'Primero', 'sort_order' => 1, 'next_grade_id' => $second->id]);
        $loose = Grade::factory()->create(['name' => 'Suelto', 'sort_order' => 4]);
        Grade::factory()->create(['name' => 'Vacío', 'sort_order' => 5]);

        // Primero: 2 avanzan, 1 reprobado, 1 pendiente.
        foreach (range(1, 2) as $_) {
            $this->withResult($this->enroll($year, $first), 'Aprobado');
        }
        $this->withResult($this->enroll($year, $first), 'Reprobado');
        $this->enroll($year, $first);
        // Segundo: 1 reprobado, 1 retirado, 1 pendiente.
        $this->withResult($this->enroll($year, $second), 'Reprobado');
        $this->enroll($year, $second, ['status' => EnrollmentStatus::Withdrawn, 'withdrawn_on' => '2026-03-01']);
        $this->enroll($year, $second);
        // Último: 1 egresa.
        $this->withResult($this->enroll($year, $final), 'Aprobado');
        // Suelto: 1 aprobado sin regla, 1 pendiente.
        $this->withResult($this->enroll($year, $loose), 'Aprobado');
        $this->enroll($year, $loose);
        // Otro año: no cuenta.
        $this->withResult($this->enroll(AcademicYear::factory()->create(), $first), 'Aprobado');

        $summary = app(AcademicYearClosing::class)->summary($year);

        $this->assertSame(
            ['advancing' => 2, 'graduated' => 1, 'approved_without_rule' => 1, 'failed' => 2, 'withdrawn' => 1, 'pending' => 3, 'total' => 10],
            $summary['totals'],
        );
        $byGrade = collect($summary['grades'])->keyBy('name');
        $this->assertSame(['Primero', 'Segundo', 'Último', 'Suelto'], collect($summary['grades'])->pluck('name')->all());
        $this->assertSame(['advancing' => 2, 'graduated' => 0, 'approved_without_rule' => 0, 'failed' => 1, 'withdrawn' => 0, 'pending' => 1, 'total' => 4], collect($byGrade['Primero'])->except(['id', 'name'])->all());
        $this->assertSame(['advancing' => 0, 'graduated' => 0, 'approved_without_rule' => 0, 'failed' => 1, 'withdrawn' => 1, 'pending' => 1, 'total' => 3], collect($byGrade['Segundo'])->except(['id', 'name'])->all());
        $this->assertSame(['advancing' => 0, 'graduated' => 1, 'approved_without_rule' => 0, 'failed' => 0, 'withdrawn' => 0, 'pending' => 0, 'total' => 1], collect($byGrade['Último'])->except(['id', 'name'])->all());
        $this->assertSame(['advancing' => 0, 'graduated' => 0, 'approved_without_rule' => 1, 'failed' => 0, 'withdrawn' => 0, 'pending' => 1, 'total' => 2], collect($byGrade['Suelto'])->except(['id', 'name'])->all());

        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resumen")->assertOk()
            ->assertSee('Aprobados que avanzan')
            ->assertSee('Egresados')
            ->assertSee('Aprobados en grado sin regla')
            ->assertSee('Reprobados')
            ->assertSee('Retirados')
            ->assertSee('Pendientes')
            ->assertSee('Primero')->assertSee('Suelto')->assertDontSee('Vacío');
    }

    public function test_the_summary_of_an_empty_year_shows_zeros_and_an_empty_message(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();

        $this->assertSame(
            ['advancing' => 0, 'graduated' => 0, 'approved_without_rule' => 0, 'failed' => 0, 'withdrawn' => 0, 'pending' => 0, 'total' => 0],
            app(AcademicYearClosing::class)->summary($year)['totals'],
        );
        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resumen")->assertOk()->assertSee('No hay matrículas en este año.');
    }

    public function test_unknown_or_malformed_year_ids_give_404(): void
    {
        $admin = $this->administrator();

        foreach (['999999', 'abc', '99999999999999999999'] as $id) {
            $this->actingAs($admin)->get("/cierre-de-ano/{$id}/resultados")->assertNotFound();
            $this->actingAs($admin)->get("/cierre-de-ano/{$id}/resumen")->assertNotFound();
            $this->actingAs($admin)->put("/cierre-de-ano/{$id}/resultados", ['results' => []])->assertNotFound();
        }
    }

    // --- Paginación e integridad del lote ---------------------------------------------

    public function test_the_results_page_paginates_by_one_hundred_keeping_filters_and_order(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $otherGrade = Grade::factory()->create();
        $this->enroll($year, $otherGrade);

        for ($i = 0; $i < 105; $i++) {
            $this->enroll($year, $grade, ['student_id' => Student::factory()->create(['last_names' => sprintf('Apellido %03d', $i)])->id]);
        }

        $first = $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}")->assertOk();
        $this->assertSame(100, substr_count($first->getContent(), '[result]'));
        $first->assertSee('name="row_count" value="100"', false)
            ->assertSee('Apellido 000')->assertSee('Apellido 099')->assertDontSee('Apellido 100')
            ->assertSee('Página 1 de 2')
            ->assertSee("grade_id={$grade->id}&amp;page=2", false);

        $second = $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}&page=2")->assertOk();
        $this->assertSame(5, substr_count($second->getContent(), '[result]'));
        $second->assertSee('name="row_count" value="5"', false)
            ->assertSee('Apellido 100')->assertSee('Apellido 104')->assertDontSee('Apellido 099')
            ->assertSee('Página 2 de 2');
    }

    public function test_row_count_only_counts_the_editable_rows_of_the_page(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $this->enroll($year, $grade);
        $this->enroll($year, $grade, ['status' => EnrollmentStatus::Withdrawn, 'withdrawn_on' => '2026-03-01']);

        $this->actingAs($admin)->get("/cierre-de-ano/{$year->id}/resultados")->assertOk()
            ->assertSee('name="row_count" value="1"', false);
    }

    public function test_a_batch_with_fewer_rows_than_row_count_is_rejected_without_saving(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $a = $this->enroll($year, $grade);
        $b = $this->enroll($year, $grade);
        $message = 'No se recibieron todos los resultados del formulario. Vuelva a intentarlo con menos filas.';

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", [
            'results' => [$a->id => ['result' => 'Aprobado']],
            'row_count' => 2,
        ])->assertSessionHasErrors(['results' => $message]);

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", [
            'results' => [$a->id => ['result' => 'Aprobado'], $b->id => ['result' => 'Aprobado']],
        ])->assertSessionHasErrors(['results' => $message]);

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados", [
            'results' => [$a->id => ['result' => 'Aprobado'], $b->id => ['result' => 'Aprobado']],
            'row_count' => 'abc',
        ])->assertSessionHasErrors(['results' => $message]);

        $this->assertNull($a->fresh()->academic_result);
        $this->assertNull($b->fresh()->academic_result);
    }

    public function test_saving_returns_to_the_same_page_and_filters(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        $a = $this->enroll($year, $grade);

        $this->actingAs($admin)->put("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}&page=2", $this->resultsPayload([$a->id => ['result' => 'Aprobado']]))
            ->assertRedirect("/cierre-de-ano/{$year->id}/resultados?grade_id={$grade->id}&page=2");
    }
}
