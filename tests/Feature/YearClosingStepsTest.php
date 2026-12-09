<?php

namespace Tests\Feature;

use App\Enums\AcademicResult;
use App\Enums\EnrollmentStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\User;
use App\Services\AcademicYearClosing;
use App\Services\EnrollmentTransition;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

/**
 * Especificación 09: pasos del cierre (resultados, prematrícula, confirmar
 * matrícula y cerrar resultados) con su avance y el paso resaltado.
 */
class YearClosingStepsTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private AcademicYear $year;

    private Grade $first;

    private Grade $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->year = AcademicYear::factory()->create(['year' => 2060]);
        $this->second = Grade::factory()->create(['name' => 'Segundo Paso', 'sort_order' => 2, 'is_final' => true]);
        $this->first = Grade::factory()->create(['name' => 'Primero Paso', 'sort_order' => 1, 'next_grade_id' => $this->second->id]);
    }

    private function enroll(Grade $grade, ?AcademicResult $result = null, bool $withdrawn = false): Enrollment
    {
        return Enrollment::factory()->create([
            'academic_year_id' => $this->year->id,
            'grade_id' => $grade->id,
            'enrolled_on' => '2060-01-10',
            'academic_result' => $result,
            'result_recorded_at' => $result === null ? null : now(),
            'result_recorded_by' => $result === null ? null : User::factory()->create()->id,
            'status' => $withdrawn ? EnrollmentStatus::Withdrawn : EnrollmentStatus::Enrolled,
            'withdrawn_on' => $withdrawn ? '2060-03-01' : null,
        ]);
    }

    /**
     * @return array{year: AcademicYear, steps: list<array<string, mixed>>, current_step: ?int}
     */
    private function row(): array
    {
        return app(AcademicYearClosing::class)->years()->first(fn (array $row): bool => $row['year']->is($this->year));
    }

    /**
     * @return array<string, mixed>
     */
    private function step(int $number): array
    {
        return collect($this->row()['steps'])->firstWhere('number', $number);
    }

    public function test_results_step_counts_enrolled_with_result_and_ignores_withdrawn(): void
    {
        $this->enroll($this->first, AcademicResult::Approved);
        $this->enroll($this->first, AcademicResult::Failed);
        $this->enroll($this->first);
        $this->enroll($this->first, null, true);

        $step = $this->step(1);

        $this->assertSame(2, $step['done']);
        $this->assertSame(3, $step['total']);
        $this->assertSame(66, $step['percent']);
        $this->assertSame('current', $step['status']);
        $this->assertSame(1, $this->row()['current_step']);
    }

    public function test_the_index_card_shows_progress_and_highlights_the_first_unfinished_step(): void
    {
        $this->enroll($this->first, AcademicResult::Approved);
        $this->enroll($this->first);
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/cierre-de-ano')
            ->assertOk()
            ->assertSee('Año 2060')
            ->assertSee('1 de 2 con resultado')
            ->assertSee('1 sin resultado.')
            ->assertSee('paso-cierre paso-actual', false)
            ->assertSee('Registrar resultados')
            ->assertSee('Crear año 2061')
            ->assertSee('Falta crear el año 2061.')
            ->assertSee('Aún no hay prematrículas: genérelas primero.');
        $this->assertSame('Resultados', $this->highlightedStepTitle('/cierre-de-ano'));
    }

    /**
     * Título del paso de la tarjeta marcado con `aria-current="step"`.
     */
    private function highlightedStepTitle(string $url): string
    {
        $html = $this->actingAs($this->administrator())->get($url)->getContent();
        $this->assertSame(1, substr_count($html, 'aria-current="step"'));
        $this->assertSame(1, preg_match('/aria-current="step"\s*>\s*<div class="paso-cierre-titulo">.*?<span>([^<]+)/s', $html, $match));

        return trim($match[1]);
    }

    public function test_steps_advance_until_every_step_is_done(): void
    {
        $admin = $this->administrator();
        $target = AcademicYear::factory()->create(['year' => 2061]);
        $this->enroll($this->first, AcademicResult::Approved);
        $this->enroll($this->first, AcademicResult::Failed);
        $this->enroll($this->second, AcademicResult::Approved);

        // Resultados completos: el paso 2 es el actual; el egresado no es elegible.
        $this->assertSame('done', $this->step(1)['status']);
        $this->assertSame(2, $this->step(2)['total']);
        $this->assertSame(0, $this->step(2)['done']);
        $this->assertSame(2, $this->row()['current_step']);
        $this->assertSame('muted', $this->step(3)['status']);

        $this->actingAs($admin)->get('/cierre-de-ano')
            ->assertSee('0 de 2 con prematrícula')
            ->assertSee('Generar prematrícula 2061')
            ->assertSee('2 sin prematrícula.');
        $this->assertSame('Prematrícula', $this->highlightedStepTitle('/cierre-de-ano'));

        app(EnrollmentTransition::class)->prepare($this->year, $target, $admin);

        $this->assertSame('done', $this->step(2)['status']);
        $this->assertSame(2, $this->step(3)['total']);
        $this->assertSame(0, $this->step(3)['done']);
        $this->assertSame(3, $this->row()['current_step']);

        $this->actingAs($admin)->get('/cierre-de-ano')
            ->assertSee('0 de 2 confirmadas')
            ->assertSee('2 por confirmar.')
            ->assertSee('Confirmar matrícula');
        $this->assertSame('Confirmar matrícula', $this->highlightedStepTitle('/cierre-de-ano'));

        app(EnrollmentTransition::class)->confirmAll($this->year, null, '2060-12-10', $admin);

        $this->assertSame('done', $this->step(3)['status']);
        $this->assertSame(4, $this->row()['current_step']);

        app(AcademicYearClosing::class)->close($this->year, $admin);
        $this->year->refresh();

        $this->assertSame(['done', 'done', 'done', 'done'], array_column($this->row()['steps'], 'status'));
        $this->assertNull($this->row()['current_step']);
        $this->actingAs($admin)->get('/cierre-de-ano')
            ->assertSee('2 de 2 confirmadas')
            ->assertSee('Reabrir resultados')
            ->assertSee('Año 2061');
    }

    public function test_a_year_without_enrollments_is_shown_compact(): void
    {
        $this->actingAs($this->administrator())->get('/cierre-de-ano')
            ->assertOk()
            ->assertSee('Sin matrículas todavía.')
            ->assertDontSee('pasos-tarjeta', false);
    }

    public function test_steps_are_only_a_guide_and_do_not_block_actions(): void
    {
        $this->enroll($this->first);
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/cierre-de-ano')
            ->assertSee(route('year-closing.close.form', $this->year), false)
            ->assertSee(route('year-closing.proposals', $this->year), false);
        $this->actingAs($admin)->get(route('year-closing.close.form', $this->year))->assertOk();
        $this->actingAs($admin)->get(route('year-closing.proposals', $this->year))->assertOk();
    }

    public function test_the_index_uses_a_fixed_number_of_queries_for_many_enrollments(): void
    {
        AcademicYear::factory()->create(['year' => 2061]);
        $this->enroll($this->first, AcademicResult::Approved);
        $this->enroll($this->first, AcademicResult::Failed);
        $service = app(AcademicYearClosing::class);

        DB::enableQueryLog();
        $service->years();
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();

        foreach (range(1, 15) as $unused) {
            $this->enroll($this->first, AcademicResult::Approved);
        }

        DB::flushQueryLog();
        $service->years();
        $this->assertSame($few, count(DB::getQueryLog()));
        $this->assertLessThanOrEqual(6, $few);
    }

    public function test_results_proposals_and_summary_show_the_step_bar_with_the_current_page_marked(): void
    {
        $admin = $this->administrator();
        $this->enroll($this->first, AcademicResult::Approved);

        $results = $this->actingAs($admin)->get(route('year-closing.results', $this->year))
            ->assertOk()->assertSee('pasos-cierre', false)->assertSee('Confirmar matrícula')->assertSee('Cerrar resultados')
            ->assertSee('Pendientes')->assertSee('Reprobados')->assertSee('Acción en bloque');
        $this->assertSame(1, substr_count($results->getContent(), 'aria-current="step"'));

        $this->actingAs($admin)->get(route('year-closing.summary', $this->year))
            ->assertOk()->assertSee('pasos-cierre', false)->assertSee('aria-current="step"', false);

        $this->actingAs($admin)->get(route('year-closing.proposals', $this->year))
            ->assertOk()->assertSee('pasos-cierre', false)->assertSee('Prematriculados')->assertSee('aria-current="step"', false);
    }
}
