<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Receipt;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Student;
use App\Services\AccountStatement;
use App\Services\FinancialReports;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

/**
 * Reportes de saldos (especificación 07): 5, estudiantes con saldo pendiente,
 * y 4, general por grado y sección.
 */
class FinancialReportsBalanceTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
    }

    private function reports(): FinancialReports
    {
        return app(FinancialReports::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function charge(Enrollment $enrollment, ChargeConcept $concept, string $amount, ?int $month = null, array $attributes = []): Charge
    {
        return Charge::factory()->create([
            'enrollment_id' => $enrollment->id,
            'charge_concept_id' => $concept->id,
            'month' => $month,
            'description' => $month === null ? $concept->name : $concept->name.' '.Charge::MONTH_NAMES[$month],
            'amount' => $amount,
        ] + $attributes);
    }

    private function other(Student $student, string $amount, string $name = 'Uniforme'): Charge
    {
        return Charge::factory()->create([
            'student_id' => $student->id,
            'charge_concept_id' => ChargeConcept::factory()->other()->create(['name' => $name.' '.Charge::query()->count()])->id,
            'description' => $name,
            'amount' => $amount,
        ]);
    }

    private function pay(Charge $charge, string $amount, string $issuedAt = '2027-03-10 09:00:00', bool $voided = false): Receipt
    {
        $factory = Receipt::factory()->paying([[$charge, $amount]]);

        return ($voided ? $factory->voided() : $factory)->create(['issued_at' => $issuedAt]);
    }

    /**
     * Otra matrícula del mismo año y grado del escenario.
     *
     * @param  array<string, mixed>  $scenario
     * @param  array<string, mixed>  $student
     * @param  array<string, mixed>  $enrollment
     */
    private function classmate(array $scenario, array $student = [], array $enrollment = []): Enrollment
    {
        return Enrollment::factory()->create($enrollment + [
            'student_id' => Student::factory()->create($student)->id,
            'academic_year_id' => $scenario['year']->id,
            'grade_id' => $scenario['grade']->id,
        ]);
    }

    // ---------------------------------------------------------------- Reporte 5

    public function test_a_partial_payment_reduces_only_what_was_paid(): void
    {
        $scenario = $this->billingScenario();
        $february = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $this->pay($february, '300.00');

        $report = $this->reports()->pendingBalances($scenario['year']);

        $this->assertSame(1, $report['totals']['students']);
        $this->assertSame(['id' => $february->id, 'description' => 'Mensualidad febrero', 'concept' => 'Mensualidad', 'amount' => '800.00', 'paid' => '300.00', 'balance' => '500.00'], $report['students'][0]['charges'][0]);
        $this->assertSame(['800.00', '300.00', '500.00'], [$report['totals']['amount'], $report['totals']['paid'], $report['totals']['balance']]);

        $this->actingAs($this->administrator())->get(route('reports.pending', ['academic_year_id' => $scenario['year']->id]))->assertOk()
            ->assertSee('L 800.00')->assertSee('L 300.00')->assertSee('L 500.00');
    }

    public function test_voided_receipts_do_not_reduce_the_balance_and_voided_charges_do_not_appear(): void
    {
        $scenario = $this->billingScenario();
        $february = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $this->pay($february, '800.00', voided: true);
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '777.00', 3, ['voided_at' => now(), 'voided_by' => $this->administrator()->id, 'void_reason' => 'Error']);

        $report = $this->reports()->pendingBalances($scenario['year']);

        $this->assertCount(1, $report['students'][0]['charges']);
        $this->assertSame('800.00', $report['totals']['balance']);
        $this->assertSame('0.00', $report['totals']['paid']);

        $this->actingAs($this->administrator())->get(route('reports.pending'))->assertOk()->assertDontSee('777.00');
    }

    public function test_students_without_a_balance_and_other_years_are_not_listed(): void
    {
        $scenario = $this->billingScenario();
        $this->pay($this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2), '800.00');

        $otherYear = AcademicYear::factory()->create(['year' => 2026]);
        $old = Enrollment::factory()->create(['academic_year_id' => $otherYear->id, 'grade_id' => $scenario['grade']->id]);
        $this->charge($old, $scenario['concepts']['monthly'], '650.00', 2);

        $report = $this->reports()->pendingBalances($scenario['year']);

        $this->assertSame([], $report['students']);
        $this->assertSame(0, $report['totals']['students']);
        $this->actingAs($this->administrator())->get(route('reports.pending', ['academic_year_id' => $scenario['year']->id]))->assertOk()
            ->assertSee('No hay estudiantes con saldo pendiente.')
            ->assertDontSee('650.00');
        $this->assertSame('650.00', $this->reports()->pendingBalances($otherYear)['totals']['balance']);
    }

    public function test_the_year_filter_does_not_depend_on_the_payment_date(): void
    {
        $scenario = $this->billingScenario();
        $february = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $march = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 3);
        $this->pay($february, '100.00', '2026-12-31 23:59:59');
        $this->pay($march, '200.00', '2028-01-01 00:00:00');

        $this->assertSame(['100.00', '200.00', '1300.00'], [
            $this->reports()->pendingBalances($scenario['year'])['students'][0]['charges'][0]['paid'],
            $this->reports()->pendingBalances($scenario['year'])['students'][0]['charges'][1]['paid'],
            $this->reports()->pendingBalances($scenario['year'])['totals']['balance'],
        ]);
    }

    public function test_the_student_balance_equals_the_account_statement_pending_of_the_year(): void
    {
        $scenario = $this->billingScenario();
        $enrollmentCharge = $this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '500.00');
        $books = $this->charge($scenario['enrollment'], $scenario['concepts']['books'], '1250.50');
        $february = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 3);
        $this->pay($enrollmentCharge, '500.00');
        $this->pay($books, '250.25');
        $this->pay($february, '100.00');
        $this->pay($february, '50.00', voided: true);
        $this->other($scenario['student'], '99.00');

        $expected = '0.00';

        foreach (app(AccountStatement::class)->activeCharges($scenario['student']) as $charge) {
            if ($charge->enrollment?->academic_year_id === $scenario['year']->id) {
                $expected = bcadd($expected, $charge->pendingTotal(), 2);
            }
        }

        $report = $this->reports()->pendingBalances($scenario['year']);

        $this->assertSame('2500.25', $expected);
        $this->assertSame($expected, $report['students'][0]['balance']);
        $this->assertSame($expected, $report['totals']['balance']);
    }

    public function test_charges_without_an_enrollment_are_listed_apart_for_the_students_in_the_result(): void
    {
        $scenario = $this->billingScenario();
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $uniform = $this->other($scenario['student'], '120.00', 'Uniforme');
        $this->pay($uniform, '20.00');
        $this->other($scenario['student'], '55.00', 'Carné')->forceFill(['voided_at' => now(), 'voided_by' => $this->administrator()->id, 'void_reason' => 'Error'])->save();

        $stranger = $this->classmate($scenario);
        $this->pay($this->charge($stranger, $scenario['concepts']['monthly'], '800.00', 2), '800.00');
        $this->other($stranger->student, '300.00', 'Excursión');

        $report = $this->reports()->pendingBalances($scenario['year']);

        $this->assertSame('800.00', $report['totals']['balance']);
        $this->assertCount(1, $report['unassigned']['students']);
        $this->assertSame($scenario['student']->id, $report['unassigned']['students'][0]['id']);
        $this->assertSame('100.00', $report['unassigned']['totals']['balance']);
        $this->assertSame('120.00', $report['unassigned']['totals']['amount']);

        $this->actingAs($this->administrator())->get(route('reports.pending'))->assertOk()
            ->assertSee('Sin matrícula asociada')
            ->assertSee('Uniforme')
            ->assertDontSee('Carné')
            ->assertDontSee('Excursión');
    }

    public function test_the_section_without_enrollment_charges_is_hidden_when_there_are_none(): void
    {
        $scenario = $this->billingScenario();
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);

        $this->actingAs($this->administrator())->get(route('reports.pending'))->assertOk()->assertDontSee('Sin matrícula asociada');
    }

    public function test_students_are_ordered_by_last_names_then_first_names_and_show_their_data(): void
    {
        $scenario = $this->billingScenario();
        $section = Section::factory()->create(['name' => 'Sección Única']);
        $career = Career::factory()->create(['name' => 'Bachillerato en Computación']);
        $scenario['enrollment']->forceFill(['section_id' => $section->id, 'career_id' => $career->id])->save();
        $scenario['student']->forceFill(['first_names' => 'Beto', 'last_names' => 'Zapata', 'dni' => '0601199001234'])->save();
        $ana = $this->classmate($scenario, ['first_names' => 'Ana', 'last_names' => 'Zapata', 'dni' => null]);
        $carlos = $this->classmate($scenario, ['first_names' => 'Carlos', 'last_names' => 'Alvarado']);

        foreach ([$scenario['enrollment'], $ana, $carlos] as $enrollment) {
            $this->charge($enrollment, $scenario['concepts']['monthly'], '800.00', 2);
        }

        $report = $this->reports()->pendingBalances($scenario['year']);

        $this->assertSame(['Carlos Alvarado', 'Ana Zapata', 'Beto Zapata'], array_column($report['students'], 'name'));
        $this->assertSame('0601-1990-01234', $report['students'][2]['dni']);
        $this->assertSame(['Primero', 'Sección Única', 'Bachillerato en Computación'], [$report['students'][2]['grade'], $report['students'][2]['section'], $report['students'][2]['career']]);

        $this->actingAs($this->administrator())->get(route('reports.pending'))->assertOk()
            ->assertSee('0601-1990-01234')
            ->assertSee('Sección Única')
            ->assertSee('Bachillerato en Computación')
            ->assertSee('<a class="boton boton-secundario boton-pequeno" href="'.route('students.account', $scenario['student']).'">', false)
            ->assertSee('Total general (3 estudiantes)');
    }

    public function test_grade_section_and_career_filters_narrow_the_result(): void
    {
        $scenario = $this->billingScenario();
        $sectionA = Section::factory()->create();
        $sectionB = Section::factory()->create();
        $career = Career::factory()->create();
        $second = Grade::factory()->create(['name' => 'Segundo']);
        $scenario['enrollment']->forceFill(['section_id' => $sectionA->id])->save();
        $other = $this->classmate($scenario, enrollment: ['section_id' => $sectionB->id, 'career_id' => $career->id]);
        $third = $this->classmate($scenario, enrollment: ['grade_id' => $second->id]);

        foreach ([$scenario['enrollment'], $other, $third] as $enrollment) {
            $this->charge($enrollment, $scenario['concepts']['monthly'], '800.00', 2);
        }

        $year = $scenario['year'];

        $this->assertSame(3, $this->reports()->pendingBalances($year)['totals']['students']);
        $this->assertSame(2, $this->reports()->pendingBalances($year, $scenario['grade']->id)['totals']['students']);
        $this->assertSame([$scenario['student']->id], array_column($this->reports()->pendingBalances($year, null, $sectionA->id)['students'], 'id'));
        $this->assertSame([$other->student_id], array_column($this->reports()->pendingBalances($year, null, null, $career->id)['students'], 'id'));
        $this->assertSame([$third->student_id], array_column($this->reports()->pendingBalances($year, $second->id)['students'], 'id'));
        $this->assertSame([$other->student_id], array_column($this->reports()->pendingBalances($year, $scenario['grade']->id, $sectionB->id, $career->id)['students'], 'id'));
    }

    public function test_the_default_year_is_the_current_calendar_year_or_the_most_recent(): void
    {
        $y2026 = AcademicYear::factory()->create(['year' => 2026]);
        $y2028 = AcademicYear::factory()->create(['year' => 2028]);
        $admin = $this->administrator();

        $this->assertSame(2028, $this->reports()->defaultYear()->year);

        $y2027 = AcademicYear::factory()->create(['year' => 2027]);
        $this->assertSame($y2027->id, $this->reports()->defaultYear()->id);

        $html = $this->actingAs($admin)->get(route('reports.pending'))->assertOk()->getContent();
        $this->assertStringContainsString('value="'.$y2027->id.'" selected', $html);
        $this->assertStringNotContainsString('value="'.$y2026->id.'" selected', $html);
        $this->assertStringNotContainsString('value="'.$y2028->id.'" selected', $html);
    }

    public function test_without_academic_years_the_reports_show_an_empty_state(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('reports.pending'))->assertOk()->assertSee('No hay años académicos registrados.');
        $this->actingAs($admin)->get(route('reports.grade'))->assertOk()->assertSee('No hay años académicos registrados.');
        $this->actingAs($admin)->get(route('reports.pending.print'))->assertOk()->assertSee('No hay años académicos registrados.');
    }

    public function test_the_pending_report_never_uses_the_words_mora_vencido_or_atrasado(): void
    {
        $scenario = $this->billingScenario();
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $this->other($scenario['student'], '10.00');
        $user = $this->userWith(['reports.view', 'reports.export']);

        foreach (['reports.pending', 'reports.pending.print', 'reports.index'] as $routeName) {
            $this->assertDoesNotMatchRegularExpression('/\b(mora|moroso|vencid[oa]s?|atrasad[oa]s?)\b/iu', $this->actingAs($user)->get(route($routeName))->assertOk()->getContent());
        }
    }

    // ---------------------------------------------------------------- Reporte 4

    public function test_matrix_cells_show_paid_and_the_paid_partial_pending_or_missing_state(): void
    {
        $scenario = $this->billingScenario();
        $enrollment = $this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '500.00');
        $february = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 3);
        $this->charge($scenario['enrollment'], $scenario['concepts']['books'], '1250.50');
        $this->pay($enrollment, '500.00');
        $this->pay($february, '300.00');
        $this->pay($february, '99.00', voided: true);

        $matrix = $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id);
        $row = $matrix['rows'][0];

        $this->assertSame(['paid' => '500.00', 'pending' => '0.00', 'status' => 'Pagado'], $row['enrollment']);
        $this->assertSame(['paid' => '300.00', 'pending' => '500.00', 'status' => 'Parcial'], $row['months'][2]);
        $this->assertSame(['paid' => '0.00', 'pending' => '800.00', 'status' => 'Pendiente'], $row['months'][3]);
        $this->assertNull($row['months'][4]);
        $this->assertSame(['paid' => '0.00', 'pending' => '1250.50', 'status' => 'Pendiente'], $row['books']);
        $this->assertNull($row['other']);
        $this->assertSame(['800.00', '2550.50'], [$row['paid'], $row['pending']]);

        $this->actingAs($this->administrator())->get(route('reports.grade', ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id]))->assertOk()
            ->assertSee('Pagado')->assertSee('Parcial')->assertSee('Pendiente')->assertSee('—', false)
            ->assertSee('N.º')->assertSee('Feb')->assertSee('Nov')->assertSee('Libros')->assertSee('Otros')
            ->assertSee('Total pagado')->assertSee('Total pendiente');
    }

    public function test_voided_charges_are_not_cells_and_a_withdrawn_student_is_marked(): void
    {
        $scenario = $this->billingScenario();
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2, ['voided_at' => now(), 'voided_by' => $this->administrator()->id, 'void_reason' => 'Error']);
        $withdrawn = $this->classmate($scenario, ['first_names' => 'Zoe', 'last_names' => 'Zuniga'], ['status' => 'Retirado', 'withdrawn_on' => '2027-03-01', 'enrolled_on' => '2027-02-01', 'withdrawal_reason' => 'Traslado']);
        $this->charge($withdrawn, $scenario['concepts']['monthly'], '800.00', 2);

        $matrix = $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id);

        $this->assertCount(2, $matrix['rows']);
        $this->assertNull($matrix['rows'][0]['months'][2]);
        $this->assertFalse($matrix['rows'][0]['withdrawn']);
        $this->assertTrue($matrix['rows'][1]['withdrawn']);
        $this->assertSame('Pendiente', $matrix['rows'][1]['months'][2]['status']);

        $this->actingAs($this->administrator())->get(route('reports.grade', ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id]))->assertOk()
            ->assertSee('Retirado');
    }

    public function test_rows_are_numbered_in_last_name_order_and_filter_by_section_career_and_shift(): void
    {
        $scenario = $this->billingScenario();
        $section = Section::factory()->create();
        $career = Career::factory()->create();
        $shift = Shift::factory()->create();
        $scenario['student']->forceFill(['first_names' => 'Beto', 'last_names' => 'Zapata'])->save();
        $alvarado = $this->classmate($scenario, ['first_names' => 'Carlos', 'last_names' => 'Alvarado'], ['section_id' => $section->id, 'career_id' => $career->id, 'shift_id' => $shift->id]);
        $other = Grade::factory()->create(['name' => 'Tercero']);
        Enrollment::factory()->create(['academic_year_id' => $scenario['year']->id, 'grade_id' => $other->id]);
        Enrollment::factory()->create(['grade_id' => $scenario['grade']->id]);

        $all = $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id);
        $this->assertSame(['Carlos Alvarado', 'Beto Zapata'], array_column($all['rows'], 'name'));
        $this->assertSame([1, 2], array_column($all['rows'], 'number'));

        foreach ([[$section->id, null, null], [null, $career->id, null], [null, null, $shift->id], [$section->id, $career->id, $shift->id]] as [$sectionId, $careerId, $shiftId]) {
            $this->assertSame([$alvarado->id], array_column($this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id, $sectionId, $careerId, $shiftId)['rows'], 'enrollmentId'));
        }

        $this->assertSame([], $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id, Section::factory()->create()->id)['rows']);
    }

    public function test_other_charges_include_the_enrollment_ones_and_the_unassigned_only_in_the_latest_year(): void
    {
        $scenario = $this->billingScenario();
        $year2026 = AcademicYear::factory()->create(['year' => 2026]);
        $year2028 = AcademicYear::factory()->create(['year' => 2028]);
        $concept = ChargeConcept::factory()->other()->create(['name' => 'Excursión']);

        // El estudiante principal está matriculado en 2026 y 2027: lo suelto va solo en 2027.
        $old = Enrollment::factory()->create(['student_id' => $scenario['student']->id, 'academic_year_id' => $year2026->id, 'grade_id' => $scenario['grade']->id]);
        $this->charge($scenario['enrollment'], $concept, '200.00', null, ['description' => 'Excursión 2027']);
        $loose = $this->other($scenario['student'], '100.00');
        $this->pay($loose, '40.00');
        $this->other($scenario['student'], '55.00', 'Carné')->forceFill(['voided_at' => now(), 'voided_by' => $this->administrator()->id, 'void_reason' => 'Error'])->save();
        $workshop = $this->charge($scenario['enrollment'], ChargeConcept::factory()->other()->create(['name' => 'Taller']), '60.00');
        $this->pay($workshop, '10.00', voided: true);

        // Otro estudiante cuya matrícula más reciente es 2028: lo suelto no aparece en 2027.
        $later = $this->classmate($scenario);
        Enrollment::factory()->create(['student_id' => $later->student_id, 'academic_year_id' => $year2028->id, 'grade_id' => $scenario['grade']->id]);
        $this->other($later->student, '300.00');

        $matrix2027 = $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id);
        $first = collect($matrix2027['rows'])->firstWhere('studentId', $scenario['student']->id);
        $second = collect($matrix2027['rows'])->firstWhere('studentId', $later->student_id);

        $this->assertSame(['paid' => '40.00', 'pending' => '320.00'], $first['other']);
        $this->assertNull($second['other']);
        $this->assertSame('40.00', $matrix2027['totals']['other']);

        $matrix2026 = $this->reports()->gradeMatrix($year2026, $scenario['grade']->id);
        $this->assertNull($matrix2026['rows'][0]['other']);
        $this->assertSame($old->id, $matrix2026['rows'][0]['enrollmentId']);

        $matrix2028 = $this->reports()->gradeMatrix($year2028, $scenario['grade']->id);
        $this->assertSame(['paid' => '0.00', 'pending' => '300.00'], $matrix2028['rows'][0]['other']);
    }

    public function test_row_and_footer_totals_add_up(): void
    {
        $scenario = $this->billingScenario();
        $second = $this->classmate($scenario);

        foreach ([[$scenario['enrollment'], '500.00', '500.00', '800.00', '300.00'], [$second, '500.00', '250.00', '800.00', '0.00']] as [$enrollment, $enrollmentAmount, $enrollmentPaid, $februaryAmount, $februaryPaid]) {
            $this->pay($this->charge($enrollment, $scenario['concepts']['enrollment'], $enrollmentAmount), $enrollmentPaid);
            $february = $this->charge($enrollment, $scenario['concepts']['monthly'], $februaryAmount, 2);

            if ($februaryPaid !== '0.00') {
                $this->pay($february, $februaryPaid);
            }
        }

        $this->pay($this->charge($second, $scenario['concepts']['books'], '1250.50'), '1250.50');

        $matrix = $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id);
        $rows = collect($matrix['rows'])->keyBy('enrollmentId');

        $this->assertSame(['800.00', '500.00'], [$rows[$scenario['enrollment']->id]['paid'], $rows[$scenario['enrollment']->id]['pending']]);
        $this->assertSame(['1500.50', '1050.00'], [$rows[$second->id]['paid'], $rows[$second->id]['pending']]);
        $this->assertSame('750.00', $matrix['totals']['enrollment']);
        $this->assertSame('300.00', $matrix['totals']['months'][2]);
        $this->assertSame('0.00', $matrix['totals']['months'][3]);
        $this->assertSame('1250.50', $matrix['totals']['books']);
        $this->assertSame(['2300.50', '1550.00'], [$matrix['totals']['paid'], $matrix['totals']['pending']]);

        $this->actingAs($this->administrator())->get(route('reports.grade', ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id]))->assertOk()
            ->assertSee('L 2,300.50')->assertSee('L 1,550.00')->assertSee('L 1,250.50');
    }

    public function test_changing_a_fee_does_not_change_the_balance_reports(): void
    {
        $scenario = $this->billingScenario();
        $this->pay($this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '500.00'), '200.00');
        $before = [$this->reports()->pendingBalances($scenario['year']), $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id)];

        DB::table('fees')->update(['amount' => '9999.00']);

        $this->assertSame($before, [$this->reports()->pendingBalances($scenario['year']), $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id)]);
    }

    public function test_without_a_grade_the_form_asks_to_select_one_without_an_error_or_amounts(): void
    {
        $scenario = $this->billingScenario();
        $this->pay($this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '500.00'), '321.00');

        $this->actingAs($this->administrator())->get(route('reports.grade'))->assertOk()
            ->assertSessionHasNoErrors()
            ->assertSee('Seleccione un grado')
            ->assertSee('name="grade_id"', false)
            ->assertDontSee('321.00')
            ->assertDontSee('Imprimir / Guardar PDF');

        $this->actingAs($this->administrator())->get(route('reports.grade.print'))->assertRedirect(route('reports.grade'));
    }

    // ---------------------------------------------------------------- Comunes

    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'pendientes, año inexistente' => ['reports.pending', ['academic_year_id' => '999999'], 'academic_year_id'],
            'pendientes, año con texto' => ['reports.pending', ['academic_year_id' => 'abc'], 'academic_year_id'],
            'pendientes, año como arreglo' => ['reports.pending', ['academic_year_id' => ['1']], 'academic_year_id'],
            'pendientes, año desbordado' => ['reports.pending', ['academic_year_id' => '99999999999999999999999'], 'academic_year_id'],
            'pendientes, grado inexistente' => ['reports.pending', ['grade_id' => '999999'], 'grade_id'],
            'pendientes, sección inexistente' => ['reports.pending', ['section_id' => '999999'], 'section_id'],
            'pendientes, carrera con texto' => ['reports.pending', ['career_id' => '1x'], 'career_id'],
            'pendientes, año cero' => ['reports.pending', ['academic_year_id' => '0'], 'academic_year_id'],
            'grado, grado inexistente' => ['reports.grade', ['grade_id' => '999999'], 'grade_id'],
            'grado, jornada inexistente' => ['reports.grade', ['grade_id' => '1', 'shift_id' => '999999'], 'grade_id'],
            'grado, jornada con texto' => ['reports.grade', ['shift_id' => 'x'], 'shift_id'],
            'grado, año inexistente' => ['reports.grade', ['academic_year_id' => '999999'], 'academic_year_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_give_validation_errors_and_never_a_server_error(string $routeName, array $query, string $field): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route($routeName, $query))->assertRedirect(route($routeName))->assertSessionHasErrors();
        $this->actingAs($admin)->get(route($routeName.'.print', $query))->assertRedirect(route($routeName))->assertSessionHasErrors();
        $this->actingAs($admin)->followingRedirects()->get(route($routeName, $query))->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function balanceRoutes(): array
    {
        return [
            'pendientes' => ['reports.pending'],
            'grado' => ['reports.grade'],
        ];
    }

    #[DataProvider('balanceRoutes')]
    public function test_balance_reports_require_the_view_permission(string $routeName): void
    {
        $scenario = $this->billingScenario();
        $this->pay($this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '500.00'), '123.45');
        $query = ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id];

        $this->get(route($routeName))->assertRedirect('/login');
        $this->actingAs($this->userWith(['reports.income', 'reports.export', 'receipts.view']))->get(route($routeName, $query))->assertForbidden();
        $this->actingAs($this->userWith(['reports.view']))->get(route($routeName, $query))->assertOk()->assertSee('123.45');
    }

    #[DataProvider('balanceRoutes')]
    public function test_print_versions_require_view_and_export_and_the_button_follows_export(string $routeName): void
    {
        $scenario = $this->billingScenario();
        $this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '500.00');
        $query = ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id];

        $this->actingAs($this->userWith(['reports.view']))->get(route($routeName.'.print', $query))->assertForbidden();
        $this->actingAs($this->userWith(['reports.export']))->get(route($routeName.'.print', $query))->assertForbidden();
        $this->actingAs($this->userWith(['reports.view']))->get(route($routeName, $query))->assertOk()
            ->assertDontSee('Imprimir / Guardar PDF')
            ->assertDontSee(route($routeName.'.print'), false);
        $this->actingAs($this->userWith(['reports.view', 'reports.export']))->get(route($routeName.'.print', $query))->assertOk();
        $this->actingAs($this->userWith(['reports.view', 'reports.export']))->get(route($routeName, $query))->assertOk()
            ->assertSee('Imprimir / Guardar PDF')
            ->assertSee(route($routeName.'.print'), false);
    }

    public function test_the_index_shows_the_balance_cards_only_with_the_view_permission(): void
    {
        $this->actingAs($this->userWith(['reports.view']))->get(route('reports.index'))->assertOk()
            ->assertSee(route('reports.pending'), false)
            ->assertSee(route('reports.grade'), false)
            ->assertDontSee(route('reports.daily'), false);

        $this->actingAs($this->userWith(['reports.income']))->get(route('reports.index'))->assertOk()
            ->assertDontSee(route('reports.pending'), false)
            ->assertDontSee(route('reports.grade'), false);
    }

    public function test_print_versions_have_letterhead_filters_generation_line_no_scripts_and_the_grade_one_is_landscape(): void
    {
        $scenario = $this->billingScenario();
        $this->pay($this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '500.00'), '200.00');
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $user = $this->userWith(['reports.view', 'reports.export']);
        $user->forceFill(['name' => 'Marta Impresora'])->save();
        $query = ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id];

        foreach ([['reports.pending.print', 'Estudiantes con saldo pendiente'], ['reports.grade.print', 'General por grado y sección']] as [$routeName, $title]) {
            $response = $this->actingAs($user)->get(route($routeName, $query))->assertOk()
                ->assertSee('Instituto Hondureño de Educación por Radio')
                ->assertSee('Sede Choluteca')
                ->assertSee('img/logo-iher.webp', false)
                ->assertSee($title)
                ->assertSee('Año académico: 2027')
                ->assertSee('Grado: Primero')
                ->assertSee('Generado el 15/03/2027 10:00 por Marta Impresora')
                ->assertSee('Volver al reporte')
                ->assertSee('L 200.00')
                ->assertDontSee('lateral-enlace', false);
            $this->assertStringNotContainsString('<script', $response->getContent());
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $response->getContent());
            $this->assertSame($routeName === 'reports.grade.print', str_contains($response->getContent(), 'size: landscape'));
        }
    }

    public function test_exactly_one_sidebar_link_is_active_in_each_new_view_and_it_points_to_reports(): void
    {
        $scenario = $this->billingScenario();
        $admin = $this->administrator();
        $query = ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id];

        foreach (['reports.pending', 'reports.grade'] as $routeName) {
            foreach ([[], $query] as $parameters) {
                $html = $this->actingAs($admin)->get(route($routeName, $parameters))->assertOk()->getContent();

                $this->assertSame(1, substr_count($html, 'lateral-enlace activo'));
                $this->assertStringContainsString('lateral-enlace activo" href="'.route('reports.index').'"', $html);
                $this->assertStringNotContainsString('<script', $html);
            }
        }
    }

    /**
     * Matrículas del escenario: la del escenario y $extra más, con apellidos
     * «Apellido 00», «Apellido 01»… y un cargo de 100.00 cada una.
     *
     * @param  array<string, mixed>  $scenario
     * @return list<Enrollment>
     */
    private function crowd(array $scenario, int $extra): array
    {
        $scenario['student']->forceFill(['last_names' => 'Apellido 00'])->save();
        $enrollments = [$scenario['enrollment']];

        for ($index = 1; $index <= $extra; $index++) {
            $enrollments[] = $this->classmate($scenario, ['last_names' => sprintf('Apellido %02d', $index)]);
        }

        foreach ($enrollments as $enrollment) {
            $this->charge($enrollment, $scenario['concepts']['monthly'], '100.00', 2);
        }

        return $enrollments;
    }

    public function test_the_pending_report_is_paginated_by_student_and_the_totals_cover_every_student(): void
    {
        $scenario = $this->billingScenario();
        $enrollments = $this->crowd($scenario, 34);
        $this->pay(Charge::query()->where('enrollment_id', $enrollments[0]->id)->firstOrFail(), '40.00');

        $first = $this->reports()->pendingBalances($scenario['year']);
        $second = $this->reports()->pendingBalances($scenario['year'], page: 2);

        $this->assertCount(30, $first['students']);
        $this->assertCount(5, $second['students']);
        $this->assertSame($scenario['student']->id, $first['students'][0]['id']);
        $this->assertSame($enrollments[30]->student_id, $second['students'][0]['id']);
        $this->assertSame(['students' => 35, 'amount' => '3500.00', 'paid' => '40.00', 'balance' => '3460.00'], $first['totals']);
        $this->assertSame($first['totals'], $second['totals']);
        $this->assertSame(['current' => 1, 'last' => 2, 'perPage' => 30, 'total' => 35], $first['page']);
        $this->assertSame(['current' => 2, 'last' => 2, 'perPage' => 30, 'total' => 35], $second['page']);
        $this->assertCount(35, array_unique(array_merge(array_column($first['students'], 'id'), array_column($second['students'], 'id'))));
        $this->assertSame('2027', $first['students'][0]['year']);
        $this->assertSame(2, $this->reports()->pendingBalances($scenario['year'], page: 99)['page']['current']);
        $this->assertSame(1, $this->reports()->pendingBalances($scenario['year'], page: 0)['page']['current']);

        $admin = $this->administrator();
        $query = ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id];

        $this->actingAs($admin)->get(route('reports.pending', $query))->assertOk()
            ->assertSee('L 3,460.00')
            ->assertSee('Página 1 de 2')
            ->assertSee('Estudiantes 1 a 30 de 35')
            ->assertSee('Total general (35 estudiantes)')
            ->assertSee('Siguiente')
            ->assertSee(e(route('reports.pending', $query + ['page' => 2])), false)
            ->assertDontSee('Apellido 34')
            ->assertSee('Año 2027 · Primero');
        $this->actingAs($admin)->get(route('reports.pending', $query + ['page' => 2]))->assertOk()
            ->assertSee('L 3,460.00')
            ->assertSee('Página 2 de 2')
            ->assertSee('Anterior')
            ->assertSee('Apellido 34')
            ->assertDontSee('Apellido 29');
        $this->actingAs($admin)->get(route('reports.pending', ['page' => 0]))->assertRedirect(route('reports.pending'))->assertSessionHasErrors('page');
    }

    public function test_the_section_without_enrollment_only_covers_the_students_of_the_page(): void
    {
        $scenario = $this->billingScenario();
        $enrollments = $this->crowd($scenario, 34);
        $this->other($enrollments[0]->student, '75.00', 'Uniforme');
        $this->other($enrollments[34]->student, '25.00', 'Camiseta');

        $first = $this->reports()->pendingBalances($scenario['year']);
        $second = $this->reports()->pendingBalances($scenario['year'], page: 2);

        $this->assertSame([$enrollments[0]->student_id], array_column($first['unassigned']['students'], 'id'));
        $this->assertSame('75.00', $first['unassigned']['totals']['balance']);
        $this->assertSame([$enrollments[34]->student_id], array_column($second['unassigned']['students'], 'id'));
        $this->assertSame('25.00', $second['unassigned']['totals']['balance']);
        $this->assertSame('3500.00', $first['totals']['balance']);

        $this->actingAs($this->administrator())->get(route('reports.pending'))->assertOk()
            ->assertSee('solo de los estudiantes de esta página');
    }

    public function test_the_print_version_lists_every_student_up_to_the_limit_and_warns_when_there_are_more(): void
    {
        $scenario = $this->billingScenario();
        $this->crowd($scenario, 4);
        $user = $this->userWith(['reports.view', 'reports.export']);
        $query = ['academic_year_id' => $scenario['year']->id];

        config(['reports.pending_print_limit' => 3]);

        $this->actingAs($user)->get(route('reports.pending.print', $query + ['page' => 2]))->assertOk()
            ->assertSee('Se muestran los primeros 3 de 5 estudiantes; filtre por grado para imprimir el resto.')
            ->assertSee('Apellido 02')
            ->assertDontSee('Apellido 03')
            ->assertSee('Estudiantes con saldo: 5')
            ->assertSee('Saldo pendiente: L 500.00')
            ->assertSee('Total general (5 estudiantes')
            ->assertSee('Año 2027');

        config(['reports.pending_print_limit' => 5]);

        $this->actingAs($user)->get(route('reports.pending.print', $query))->assertOk()
            ->assertDontSee('Se muestran los primeros')
            ->assertSee('Apellido 04');

        $this->assertSame(500, FinancialReports::PENDING_PRINT_LIMIT);
        $this->assertCount(5, $this->reports()->pendingBalances($scenario['year'], perPage: FinancialReports::PENDING_PRINT_LIMIT)['students']);
    }

    public function test_the_grade_filter_options_follow_the_sort_order_then_the_name(): void
    {
        $this->billingScenario();
        Grade::factory()->create(['name' => 'Zeta', 'sort_order' => 1]);
        Grade::factory()->create(['name' => 'Beta', 'sort_order' => 2]);
        Grade::factory()->create(['name' => 'Alfa', 'sort_order' => 2]);

        $names = array_column($this->reports()->balanceFilterOptions()['grades'], 'name');

        $this->assertSame(['Primero', 'Zeta', 'Alfa', 'Beta'], $names);
        $this->actingAs($this->administrator())->get(route('reports.grade'))->assertOk()
            ->assertSeeInOrder(['>Primero<', '>Zeta<', '>Alfa<', '>Beta<'], false);
    }

    public function test_the_matrix_year_filter_does_not_depend_on_the_payment_date(): void
    {
        $scenario = $this->billingScenario();
        $enrollment = $this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '500.00');
        $march = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 3);
        $this->pay($enrollment, '500.00', '2026-12-31 23:59:59');
        $this->pay($march, '200.00', '2028-01-01 00:00:00');

        $row = $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id)['rows'][0];

        $this->assertSame(['paid' => '500.00', 'pending' => '0.00', 'status' => 'Pagado'], $row['enrollment']);
        $this->assertSame(['paid' => '200.00', 'pending' => '600.00', 'status' => 'Parcial'], $row['months'][3]);
        $this->assertSame(['700.00', '600.00'], [$row['paid'], $row['pending']]);
    }

    public function test_a_matrix_cell_adds_the_payments_of_different_receipts(): void
    {
        $scenario = $this->billingScenario();
        $february = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $march = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 3);
        $this->pay($february, '300.00');
        $this->pay($february, '500.00', '2027-03-12 09:00:00');
        $this->pay($february, '50.00', '2027-03-13 09:00:00', voided: true);
        $this->pay($march, '300.00');
        $this->pay($march, '400.00', '2027-03-12 09:00:00');

        $row = $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id)['rows'][0];

        $this->assertSame(['paid' => '800.00', 'pending' => '0.00', 'status' => 'Pagado'], $row['months'][2]);
        $this->assertSame(['paid' => '700.00', 'pending' => '100.00', 'status' => 'Parcial'], $row['months'][3]);
        $this->assertSame(['1500.00', '100.00'], [$row['paid'], $row['pending']]);
    }

    public function test_the_paid_amounts_are_looked_up_only_for_the_charges_of_the_report(): void
    {
        $scenario = $this->billingScenario();
        $charge = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $this->pay($charge, '300.00');

        DB::enableQueryLog();
        $pending = $this->reports()->pendingBalances($scenario['year']);
        $matrix = $this->reports()->gradeMatrix($scenario['year'], $scenario['grade']->id);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertSame('500.00', $pending['totals']['balance']);
        $this->assertSame('300.00', $matrix['rows'][0]['paid']);

        $derived = array_filter($queries, fn (string $sql): bool => stripos($sql, 'sum(payments.amount)') !== false || stripos($sql, 'sum(`payments`.`amount`)') !== false);
        $this->assertNotEmpty($derived);

        foreach ($derived as $sql) {
            $this->assertMatchesRegularExpression('/`?payments`?\.`?charge_id`? in \(select/i', $sql);
        }
    }

    public function test_the_grade_print_version_uses_a_compact_matrix_with_a_legend(): void
    {
        $scenario = $this->billingScenario();
        $enrollment = $this->charge($scenario['enrollment'], $scenario['concepts']['enrollment'], '1500.00');
        $february = $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 2);
        $this->charge($scenario['enrollment'], $scenario['concepts']['monthly'], '800.00', 3);
        $this->pay($enrollment, '1500.00');
        $this->pay($february, '300.00');
        $user = $this->userWith(['reports.view', 'reports.export']);

        $response = $this->actingAs($user)->get(route('reports.grade.print', ['academic_year_id' => $scenario['year']->id, 'grade_id' => $scenario['grade']->id]))->assertOk()
            ->assertSee('size: landscape')
            ->assertSee('Parcial (abono)')
            ->assertSee('Sin cargo')
            ->assertSee('tabla-matriz-compacta', false)
            ->assertSee('matriz-pagado">1,500.00', false)
            ->assertSee('matriz-parcial">300.00', false)
            ->assertSee('matriz-pendiente">0.00', false)
            ->assertDontSee('<th>N.º</th>', false);

        $this->assertStringNotContainsString('>L 1,500.00', $response->getContent());
    }
}
