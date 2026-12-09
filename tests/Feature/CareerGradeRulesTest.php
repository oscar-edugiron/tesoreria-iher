<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\EnrollmentProposal;
use App\Models\Grade;
use App\Models\Student;
use App\Models\User;
use App\Services\AcademicYearClosing;
use App\Services\CareerGradeRules;
use App\Services\EnrollmentTransition;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

/**
 * Especificación 10: carreras por grado, validación de matrículas y egreso
 * según la carrera en el cierre de año.
 */
class CareerGradeRulesTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private AcademicYear $source;

    private AcademicYear $target;

    private Grade $first;

    private Grade $tenth;

    private Grade $eleventh;

    private Grade $twelfth;

    private Career $bch;

    private Career $btpi;

    private Career $btp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = AcademicYear::factory()->create(['year' => 2040]);
        $this->target = AcademicYear::factory()->create(['year' => 2041]);

        $this->twelfth = Grade::factory()->requiringCareer()->create(['name' => 'Doceavo', 'sort_order' => 12, 'is_final' => true]);
        $this->eleventh = Grade::factory()->requiringCareer()->create(['name' => 'Undécimo', 'sort_order' => 11, 'next_grade_id' => $this->twelfth->id]);
        $this->tenth = Grade::factory()->create(['name' => 'Décimo', 'sort_order' => 10, 'next_grade_id' => $this->eleventh->id]);
        $this->first = Grade::factory()->create(['name' => 'Primero', 'sort_order' => 1, 'next_grade_id' => $this->tenth->id]);

        $this->bch = Career::factory()->offeredIn([$this->eleventh], $this->eleventh)->create(['name' => 'BCH']);
        $this->btpi = Career::factory()->offeredIn([$this->eleventh, $this->twelfth], $this->twelfth)->create(['name' => 'BTPI']);
        $this->btp = Career::factory()->offeredIn([$this->eleventh, $this->twelfth], $this->twelfth)->create(['name' => 'BTP en Administración de Empresas']);
    }

    private function base(): string
    {
        return "/cierre-de-ano/{$this->source->id}";
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function enroll(Grade $grade, ?Career $career, ?string $result, array $attributes = []): Enrollment
    {
        $enrollment = Enrollment::factory()->create(array_merge([
            'academic_year_id' => $this->source->id,
            'grade_id' => $grade->id,
            'career_id' => $career?->id,
            'enrolled_on' => '2040-01-10',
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
     * @return array<string, mixed>
     */
    private function enrollmentPayload(Grade $grade, ?Career $career): array
    {
        return [
            'academic_year_id' => $this->target->id,
            'grade_id' => $grade->id,
            'career_id' => $career?->id,
            'enrolled_on' => now()->toDateString(),
        ];
    }

    private function prepare(User $admin): void
    {
        $this->actingAs($admin)->post($this->base().'/preparar', ['target_academic_year_id' => $this->target->id])->assertSessionHasNoErrors();
    }

    private function proposalFor(Enrollment $source): ?EnrollmentProposal
    {
        return EnrollmentProposal::query()->where('source_enrollment_id', $source->id)->first();
    }

    // Modelo de datos

    public function test_relations_between_careers_and_grades_work(): void
    {
        $this->assertEqualsCanonicalizing([$this->eleventh->id, $this->twelfth->id], $this->btpi->grades()->pluck('grades.id')->all());
        $this->assertEqualsCanonicalizing([$this->bch->id, $this->btpi->id, $this->btp->id], $this->eleventh->careers()->pluck('careers.id')->all());
        $this->assertTrue($this->bch->finalGrade->is($this->eleventh));
        $this->assertFalse($this->first->fresh()->requires_career);
    }

    public function test_a_career_cannot_be_linked_twice_to_the_same_grade_in_the_database(): void
    {
        $this->expectException(QueryException::class);

        DB::table('career_grade')->insert(['career_id' => $this->bch->id, 'grade_id' => $this->eleventh->id]);
    }

    public function test_a_grade_with_careers_cannot_be_deleted_in_the_database(): void
    {
        $this->expectException(QueryException::class);

        DB::table('grades')->where('id', $this->eleventh->id)->delete();
    }

    // Criterios 1 a 3: validación de matrículas

    public function test_enrollment_from_first_to_tenth_with_a_career_is_rejected_and_without_it_is_accepted(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->enrollmentPayload($this->first, $this->bch))
            ->assertSessionHasErrors(['career_id' => 'El grado Primero no lleva carrera.']);
        $this->assertSame(0, $student->enrollments()->count());

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->enrollmentPayload($this->tenth, null))->assertSessionHasNoErrors();
        $this->assertSame(1, $student->enrollments()->count());
    }

    public function test_enrollment_in_a_grade_that_requires_a_career_needs_a_career_offered_there(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $elsewhere = Career::factory()->create(['name' => 'Otra']);

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->enrollmentPayload($this->eleventh, null))
            ->assertSessionHasErrors(['career_id' => 'Seleccione la carrera para el grado Undécimo.']);
        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->enrollmentPayload($this->eleventh, $elsewhere))
            ->assertSessionHasErrors(['career_id' => 'La carrera Otra no se ofrece en el grado Undécimo.']);
        $this->assertSame(0, $student->enrollments()->count());

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->enrollmentPayload($this->eleventh, $this->bch))->assertSessionHasNoErrors();
        $this->assertSame($this->bch->id, $student->enrollments()->first()->career_id);
    }

    public function test_twelfth_with_bch_is_rejected(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->enrollmentPayload($this->twelfth, $this->bch))
            ->assertSessionHasErrors(['career_id' => 'La carrera BCH no se ofrece en el grado Doceavo.']);

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->enrollmentPayload($this->twelfth, $this->btpi))->assertSessionHasNoErrors();
    }

    public function test_correcting_the_grade_to_one_that_breaks_the_rule_is_rejected(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enroll($this->tenth, null, null);

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), [
            'academic_year_id' => $this->source->id,
            'grade_id' => $this->eleventh->id,
            'career_id' => null,
            'enrolled_on' => '2040-01-10',
        ])->assertSessionHasErrors(['career_id' => 'Seleccione la carrera para el grado Undécimo.']);
        $this->assertSame($this->tenth->id, $enrollment->fresh()->grade_id);
    }

    public function test_correcting_other_fields_of_a_legacy_enrollment_does_not_fail_on_its_career(): void
    {
        $admin = $this->administrator();
        $newDate = now()->subDay()->toDateString();
        $legacy = $this->enroll($this->first, $this->bch, null);
        Charge::factory()->create(['enrollment_id' => $legacy->id]);
        $payload = [
            'academic_year_id' => $this->source->id,
            'grade_id' => $this->first->id,
            'career_id' => $this->bch->id,
            'enrolled_on' => $newDate,
        ];

        $this->actingAs($admin)->put(route('enrollments.update', $legacy), $payload)->assertSessionHasNoErrors();
        $this->assertSame($newDate, $legacy->fresh()->enrolled_on->toDateString());

        // Si se toca la carrera, la regla vuelve a aplicarse.
        $this->actingAs($admin)->put(route('enrollments.update', $legacy), ['career_id' => $this->btpi->id] + $payload)
            ->assertSessionHasErrors('career_id');
    }

    public function test_enrollment_forms_list_the_grades_of_each_career_and_the_help_text(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $enrollment = $this->enroll($this->eleventh, $this->bch, null);

        foreach ([route('enrollments.create', $student), route('enrollments.edit', $enrollment)] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('BCH (Undécimo)', $html);
            $this->assertStringContainsString('BTPI (Undécimo, Doceavo)', $html);
            $this->assertStringContainsString('De Primero a Décimo se deja sin carrera.', $html);
            $this->assertStringNotContainsString('<script', $html);
        }
    }

    // Criterios 4 a 8: egreso, avance y resumen

    public function test_eleventh_approved_with_bch_graduates_and_with_btpi_advances_with_the_career(): void
    {
        $admin = $this->administrator();
        $withBch = $this->enroll($this->eleventh, $this->bch, 'Aprobado');
        $withBtpi = $this->enroll($this->eleventh, $this->btpi, 'Aprobado');

        $this->prepare($admin);

        $this->assertNull($this->proposalFor($withBch));
        $proposal = $this->proposalFor($withBtpi);
        $this->assertSame($this->twelfth->id, $proposal->grade_id);
        $this->assertSame($this->btpi->id, $proposal->career_id);
    }

    public function test_the_student_page_marks_graduates_according_to_the_career(): void
    {
        $admin = $this->administrator();
        $graduate = $this->enroll($this->eleventh, $this->bch, 'Aprobado');
        $advancing = $this->enroll($this->eleventh, $this->btpi, 'Aprobado');

        $this->actingAs($admin)->get(route('students.show', $graduate->student_id))->assertOk()
            ->assertSee('Egresado');
        $this->actingAs($admin)->get(route('students.show', $advancing->student_id))->assertOk()
            ->assertSee('Aprobado')->assertDontSee('Egresado');
    }

    public function test_twelfth_approved_with_btpi_graduates(): void
    {
        $admin = $this->administrator();
        $graduate = $this->enroll($this->twelfth, $this->btpi, 'Aprobado');

        $this->prepare($admin);

        $this->assertNull($this->proposalFor($graduate));
        $summary = app(AcademicYearClosing::class)->summary($this->source);
        $this->assertSame(1, $summary['totals']['graduated']);
        $this->assertSame(0, $summary['totals']['advancing']);
    }

    public function test_tenth_approved_goes_to_eleventh_without_a_career_and_is_marked(): void
    {
        $admin = $this->administrator();
        $source = $this->enroll($this->tenth, null, 'Aprobado');

        $this->prepare($admin);

        $proposal = $this->proposalFor($source);
        $this->assertSame($this->eleventh->id, $proposal->grade_id);
        $this->assertNull($proposal->career_id);

        $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->tenth->id)->assertOk()->assertSee('Falta elegir la carrera');
    }

    public function test_confirming_a_proposal_without_a_valid_career_fails_until_a_career_is_chosen(): void
    {
        $admin = $this->administrator();
        $source = $this->enroll($this->tenth, null, 'Aprobado');
        $this->prepare($admin);
        $proposal = $this->proposalFor($source);

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()])
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 0 && $result['failed'][0]['reason'] === 'Falta elegir la carrera.');
        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());

        $this->actingAs($admin)->put($this->base()."/propuestas/{$proposal->id}", [
            'decision' => 'Matricular',
            'grade_id' => $this->eleventh->id,
            'career_id' => $this->bch->id,
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->tenth->id)->assertOk()->assertDontSee('Falta elegir la carrera');

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()])
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['created'] === 1 && $result['failed'] === []);
        $created = Enrollment::query()->where('academic_year_id', $this->target->id)->sole();
        $this->assertSame($this->bch->id, $created->career_id);
        $this->assertSame($this->eleventh->id, $created->grade_id);
    }

    public function test_confirming_with_a_career_not_offered_in_the_grade_fails_with_the_reason(): void
    {
        $admin = $this->administrator();
        $source = $this->enroll($this->tenth, null, 'Aprobado');
        $this->prepare($admin);
        $proposal = $this->proposalFor($source);
        $proposal->forceFill(['grade_id' => $this->twelfth->id, 'career_id' => $this->bch->id, 'manually_set' => true])->save();

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()])
            ->assertSessionHas('transition_result', fn (array $result): bool => $result['failed'][0]['reason'] === 'La carrera BCH no se ofrece en el grado Doceavo.');
        $this->assertSame(0, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
    }

    public function test_failed_in_eleventh_with_btpi_repeats_the_same_grade_and_career(): void
    {
        $admin = $this->administrator();
        $source = $this->enroll($this->eleventh, $this->btpi, 'Reprobado');

        $this->prepare($admin);

        $proposal = $this->proposalFor($source);
        $this->assertSame($this->eleventh->id, $proposal->grade_id);
        $this->assertSame($this->btpi->id, $proposal->career_id);
    }

    public function test_the_career_is_dropped_when_the_next_grade_does_not_require_one(): void
    {
        $admin = $this->administrator();
        $other = Grade::factory()->create(['name' => 'Sin carrera', 'sort_order' => 20]);
        $this->twelfth->forceFill(['is_final' => false, 'next_grade_id' => $other->id, 'requires_career' => false])->save();
        $source = $this->enroll($this->eleventh, $this->btpi, 'Aprobado');

        $this->prepare($admin);

        $proposal = $this->proposalFor($source);
        $this->assertSame($this->twelfth->id, $proposal->grade_id);
        $this->assertNull($proposal->career_id);
    }

    public function test_career_that_is_not_offered_in_the_next_grade_is_dropped_and_marked(): void
    {
        $admin = $this->administrator();
        $this->btp->grades()->detach($this->twelfth->id);
        $source = $this->enroll($this->eleventh, $this->btp, 'Aprobado');

        $this->prepare($admin);

        $proposal = $this->proposalFor($source);
        $this->assertSame($this->twelfth->id, $proposal->grade_id);
        $this->assertNull($proposal->career_id);

        $this->actingAs($admin)->get($this->base().'/propuestas?grade_id='.$this->eleventh->id)->assertSee('Falta elegir la carrera');
    }

    public function test_the_summary_breaks_down_graduates_by_career_and_grade(): void
    {
        $admin = $this->administrator();
        $this->enroll($this->eleventh, $this->bch, 'Aprobado');
        $this->enroll($this->eleventh, $this->bch, 'Aprobado');
        $this->enroll($this->eleventh, $this->btpi, 'Aprobado');
        $this->enroll($this->twelfth, $this->btpi, 'Aprobado');
        $this->enroll($this->twelfth, $this->btp, 'Reprobado');
        $this->enroll($this->twelfth, $this->btp, null);

        $summary = app(AcademicYearClosing::class)->summary($this->source);

        $this->assertSame(3, $summary['totals']['graduated']);
        $this->assertSame(1, $summary['totals']['advancing']);
        $this->assertSame(0, $summary['totals']['approved_without_rule']);
        $this->assertEqualsCanonicalizing([
            ['career' => 'BCH', 'grade' => 'Undécimo', 'total' => 2],
            ['career' => 'BTPI', 'grade' => 'Doceavo', 'total' => 1],
        ], $summary['graduates_by_career']);

        $html = $this->actingAs($admin)->get($this->base().'/resumen')->assertOk()->assertSee('Egresados por carrera')->getContent();
        $this->assertMatchesRegularExpression('#BCH\s*·\s*Undécimo#u', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_the_summary_and_the_proposals_agree_on_who_graduates(): void
    {
        $admin = $this->administrator();
        $eleventhBch = $this->enroll($this->eleventh, $this->bch, 'Aprobado');
        $eleventhBtpi = $this->enroll($this->eleventh, $this->btpi, 'Aprobado');
        $twelfthBtpi = $this->enroll($this->twelfth, $this->btpi, 'Aprobado');
        $tenth = $this->enroll($this->tenth, null, 'Aprobado');
        $first = $this->enroll($this->first, null, 'Aprobado');
        $legacy = $this->enroll($this->twelfth, null, 'Aprobado');
        $all = [$eleventhBch, $eleventhBtpi, $twelfthBtpi, $tenth, $first, $legacy];

        $summary = app(AcademicYearClosing::class)->summary($this->source);
        $preview = app(EnrollmentTransition::class)->preview($this->source, $this->target);
        $this->prepare($admin);

        $graduated = collect($all)->filter(fn (Enrollment $enrollment): bool => $this->proposalFor($enrollment) === null)->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$eleventhBch->id, $twelfthBtpi->id, $legacy->id], $graduated);
        $this->assertSame(3, $summary['totals']['graduated']);
        $this->assertSame(3, $preview['graduated']);
        $this->assertSame(3, $summary['totals']['advancing']);
    }

    public function test_an_approved_with_a_career_that_ends_in_another_grade_in_a_grade_without_next_or_final_has_no_rule_in_both_places(): void
    {
        $admin = $this->administrator();
        $dead = Grade::factory()->requiringCareer()->create(['name' => 'Sin salida', 'sort_order' => 13]);
        $career = Career::factory()->offeredIn([$dead, $this->twelfth], $this->twelfth)->create(['name' => 'Egresa lejos']);
        $source = $this->enroll($dead, $career, 'Aprobado');

        $summary = app(AcademicYearClosing::class)->summary($this->source);
        $preview = app(EnrollmentTransition::class)->preview($this->source, $this->target);
        $this->prepare($admin);

        $this->assertFalse(app(CareerGradeRules::class)->graduates($source));
        $this->assertSame(1, $summary['totals']['approved_without_rule']);
        $this->assertSame(0, $summary['totals']['graduated']);
        $this->assertSame(0, $summary['totals']['advancing']);
        $this->assertSame(1, $preview['without_rule']);
        $this->assertSame(0, $preview['graduated']);
        $this->assertSame([], $summary['graduates_by_career']);
        $this->assertNull($this->proposalFor($source));
    }

    public function test_a_final_grade_graduates_even_if_the_career_ends_in_another_grade_in_both_places(): void
    {
        $admin = $this->administrator();
        $career = Career::factory()->offeredIn([$this->eleventh, $this->twelfth], $this->eleventh)->create(['name' => 'Egresa antes']);
        $source = $this->enroll($this->twelfth, $career, 'Aprobado');

        $summary = app(AcademicYearClosing::class)->summary($this->source);
        $preview = app(EnrollmentTransition::class)->preview($this->source, $this->target);
        $this->prepare($admin);

        $this->assertTrue(app(CareerGradeRules::class)->graduates($source));
        $this->assertTrue($source->isGraduated());
        $this->assertSame(1, $summary['totals']['graduated']);
        $this->assertSame(0, $summary['totals']['approved_without_rule']);
        $this->assertSame(1, $preview['graduated']);
        $this->assertSame(0, $preview['without_rule']);
        $this->assertSame([['career' => 'Egresa antes', 'grade' => 'Doceavo', 'total' => 1]], $summary['graduates_by_career']);
        $this->assertNull($this->proposalFor($source));
    }

    public function test_is_graduated_follows_the_career_rule(): void
    {
        $this->assertTrue($this->enroll($this->eleventh, $this->bch, 'Aprobado')->isGraduated());
        $this->assertFalse($this->enroll($this->eleventh, $this->btpi, 'Aprobado')->isGraduated());
        $this->assertTrue($this->enroll($this->twelfth, $this->btpi, 'Aprobado')->isGraduated());
        $this->assertFalse($this->enroll($this->eleventh, $this->bch, 'Reprobado')->isGraduated());
        $this->assertFalse($this->enroll($this->eleventh, $this->bch, null)->isGraduated());
    }

    public function test_confirming_proposals_never_creates_or_changes_charges(): void
    {
        $admin = $this->administrator();
        $source = $this->enroll($this->eleventh, $this->btpi, 'Aprobado');
        Charge::factory()->create(['enrollment_id' => $source->id, 'amount' => '100.00']);
        $this->prepare($admin);
        $proposal = $this->proposalFor($source);
        $before = DB::table('charges')->orderBy('id')->get()->all();

        $this->actingAs($admin)->post($this->base().'/propuestas/confirmar', ['proposals' => [$proposal->id], 'enrolled_on' => now()->toDateString()]);

        $this->assertSame(1, Enrollment::query()->where('academic_year_id', $this->target->id)->count());
        $this->assertEquals($before, DB::table('charges')->orderBy('id')->get()->all());
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('receipts')->count());
    }

    // Matrículas del año en el cierre

    public function test_the_results_screen_flags_enrollments_that_break_the_rule(): void
    {
        $admin = $this->administrator();
        $this->enroll($this->first, $this->bch, null);
        $this->enroll($this->eleventh, null, null);
        $this->enroll($this->twelfth, $this->btpi, null);

        $html = $this->actingAs($admin)->get($this->base().'/resultados')->assertOk()->getContent();

        $this->assertStringContainsString('El grado Primero no lleva carrera.', $html);
        $this->assertStringContainsString('Seleccione la carrera para el grado Undécimo.', $html);
        $this->assertSame(2, substr_count($html, 'class="aviso-fila"'));
        $this->assertStringNotContainsString('<script', $html);
    }

    // Organización académica

    public function test_the_admin_configures_a_grade_requiring_career(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/grades', ['name' => 'Nuevo', 'sort_order' => 30, 'requires_career' => '1'])->assertSessionHasNoErrors();
        $grade = Grade::query()->where('name', 'Nuevo')->firstOrFail();
        $this->assertTrue($grade->requires_career);

        $this->actingAs($admin)->put("/catalogs/grades/{$grade->id}", ['name' => 'Nuevo', 'sort_order' => 30])->assertSessionHasNoErrors();
        $this->assertFalse($grade->fresh()->requires_career);
    }

    public function test_a_grade_cannot_stop_requiring_career_while_a_career_is_offered_there(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->put("/catalogs/grades/{$this->eleventh->id}", ['name' => 'Undécimo', 'sort_order' => 11, 'next_grade_id' => $this->twelfth->id])
            ->assertSessionHasErrors('requires_career');
        $this->assertTrue($this->eleventh->fresh()->requires_career);
    }

    public function test_the_admin_creates_a_career_with_its_grades_and_final_grade(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/careers', [
            'name' => 'Nueva carrera',
            'grade_ids' => [$this->eleventh->id, $this->twelfth->id],
            'final_grade_id' => $this->twelfth->id,
        ])->assertSessionHasNoErrors();

        $career = Career::query()->where('name', 'Nueva carrera')->firstOrFail();
        $this->assertEqualsCanonicalizing([$this->eleventh->id, $this->twelfth->id], $career->grades()->pluck('grades.id')->all());
        $this->assertSame($this->twelfth->id, $career->final_grade_id);
    }

    public function test_the_admin_updates_the_grades_of_a_career_and_can_clear_them(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->put("/catalogs/careers/{$this->btpi->id}", ['name' => 'BTPI', 'grade_ids' => [$this->twelfth->id], 'final_grade_id' => $this->twelfth->id])
            ->assertSessionHasNoErrors();
        $this->assertSame([$this->twelfth->id], $this->btpi->grades()->pluck('grades.id')->all());

        $this->actingAs($admin)->put("/catalogs/careers/{$this->btpi->id}", ['name' => 'BTPI'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->btpi->grades()->count());
        $this->assertNull($this->btpi->fresh()->final_grade_id);
    }

    public function test_a_career_cannot_be_offered_in_a_grade_that_does_not_require_one(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/careers', ['name' => 'Mala', 'grade_ids' => [$this->first->id]])
            ->assertSessionHasErrors('grade_ids');
        $this->assertSame(0, Career::query()->where('name', 'Mala')->count());
    }

    public function test_the_final_grade_of_a_career_must_be_one_of_its_grades(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/careers', ['name' => 'Mala', 'grade_ids' => [$this->eleventh->id], 'final_grade_id' => $this->twelfth->id])
            ->assertSessionHasErrors('final_grade_id');
        $this->actingAs($admin)->post('/catalogs/careers', ['name' => 'Mala', 'final_grade_id' => $this->twelfth->id])
            ->assertSessionHasErrors('final_grade_id');
        $this->assertSame(0, Career::query()->where('name', 'Mala')->count());
    }

    public function test_unknown_or_inactive_grades_are_rejected_for_a_career(): void
    {
        $admin = $this->administrator();
        $inactive = Grade::factory()->requiringCareer()->inactive()->create();

        $this->actingAs($admin)->post('/catalogs/careers', ['name' => 'Mala', 'grade_ids' => [999999]])->assertSessionHasErrors('grade_ids.0');
        $this->actingAs($admin)->post('/catalogs/careers', ['name' => 'Mala', 'grade_ids' => [$inactive->id]])->assertSessionHasErrors('grade_ids.0');
        $this->assertSame(0, Career::query()->where('name', 'Mala')->count());
    }

    public function test_the_lists_and_forms_show_the_career_configuration(): void
    {
        $admin = $this->administrator();
        $inactive = Grade::factory()->requiringCareer()->inactive()->create(['name' => 'Cerrado']);
        $this->bch->grades()->attach($inactive->id);

        $careers = $this->actingAs($admin)->get('/catalogs/careers')->assertOk()->getContent();
        $this->assertStringContainsString('Se ofrece en', $careers);
        $this->assertStringContainsString('Egresa en', $careers);
        $this->assertStringContainsString('Undécimo, Doceavo', $careers);

        $grades = $this->actingAs($admin)->get('/catalogs/grades')->assertOk()->getContent();
        $this->assertStringContainsString('Obligatoria', $grades);

        $edit = $this->actingAs($admin)->get("/catalogs/careers/{$this->bch->id}/edit")->assertOk()->getContent();
        $this->assertStringContainsString('name="grade_ids[]"', $edit);
        $this->assertStringContainsString('Cerrado (inactivo)', $edit);
        $this->assertStringContainsString('name="final_grade_id"', $edit);

        $this->actingAs($admin)->get("/catalogs/grades/{$this->eleventh->id}/edit")->assertOk()->assertSee('Exige carrera');
        $this->actingAs($admin)->get('/catalogs/careers/create')->assertOk()->assertSee('Se ofrece en');

        foreach (['/catalogs/careers', '/catalogs/grades', '/catalogs/careers/create', "/catalogs/careers/{$this->bch->id}/edit"] as $url) {
            $html = $this->actingAs($admin)->get($url)->getContent();
            $this->assertStringNotContainsString('<script', $html);
            $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        }
    }

    public function test_shifts_and_sections_are_not_affected(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/catalogs/shifts', ['name' => 'Mañana', 'grade_ids' => [$this->eleventh->id], 'requires_career' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/catalogs/sections', ['name' => 'A'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/catalogs/shifts')->assertOk()->assertDontSee('Se ofrece en');
    }

    public function test_only_catalog_managers_can_configure_careers(): void
    {
        $cashier = $this->userWith(['dashboard.view']);

        $this->actingAs($cashier)->get('/catalogs/careers')->assertForbidden();
        $this->actingAs($cashier)->post('/catalogs/careers', ['name' => 'X'])->assertForbidden();
        $this->actingAs($cashier)->put("/catalogs/careers/{$this->bch->id}", ['name' => 'X'])->assertForbidden();
        $this->actingAs($cashier)->get($this->base().'/resumen')->assertForbidden();
        $this->actingAs($cashier)->get($this->base().'/resultados')->assertForbidden();
    }
}
