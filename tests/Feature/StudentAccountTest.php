<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class StudentAccountTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $student = Student::factory()->create();

        $this->get("/students/{$student->id}/account")->assertRedirect('/login');
    }

    public function test_users_without_permission_get_forbidden(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $student = Student::factory()->create();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {
            $this->actingAs($user)
                ->get(route('students.account', $student))->assertForbidden();
        }
    }

    public function test_inactive_account_is_sent_to_login(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->get(route('students.account', $student))->assertRedirect('/login');
    }

    public function test_nonexistent_student_gives_404(): void
    {
        $this->actingAs($this->administrator())->get('/students/999/account')->assertNotFound();
    }

    public function test_view_only_user_sees_the_account_without_action_links(): void
    {
        $user = $this->userWith(['charges.view']);
        $charge = Charge::factory()->other()->create(['description' => 'Uniforme de gala', 'amount' => '1250.00']);

        $this->actingAs($user)->get(route('students.account', $charge->student))->assertOk()
            ->assertSee('Uniforme de gala')
            ->assertSee('L 1,250.00')
            ->assertDontSee('Registrar otro cobro')
            ->assertDontSee('Anular')
            ->assertSee('Volver a la ficha');
    }

    public function test_actions_appear_only_with_the_matching_permission(): void
    {
        $charge = Charge::factory()->other()->create();
        $account = route('students.account', $charge->student);

        $creator = $this->userWith(['charges.view', 'charges.create']);
        $this->actingAs($creator)->get($account)->assertOk()
            ->assertSee('Registrar otro cobro')
            ->assertSee(route('students.charges.create', $charge->student), false)
            ->assertDontSee(route('charges.void.form', $charge), false);

        $admin = $this->administrator();
        $this->actingAs($admin)->get($account)->assertOk()
            ->assertSee('Registrar otro cobro')
            ->assertSee(route('charges.void.form', $charge), false)
            ->assertSee(route('students.show', $charge->student), false);
    }

    public function test_empty_account_shows_a_message(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['first_names' => 'María Elena']);

        $this->actingAs($admin)->get(route('students.account', $student))->assertOk()
            ->assertSee('Estado de cuenta | Tesorería IHER')
            ->assertSee('María Elena')
            ->assertSee('No hay cargos registrados.')
            ->assertSee('L 0.00');
    }

    public function test_charges_are_ordered_by_year_descending_then_kind_month_and_id(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $y2026 = AcademicYear::factory()->create(['year' => 2026]);
        $y2027 = AcademicYear::factory()->create(['year' => 2027]);
        $e2026 = Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $y2026->id]);
        $e2027 = Enrollment::factory()->create(['student_id' => $student->id, 'academic_year_id' => $y2027->id]);
        $enrollment = ChargeConcept::factory()->enrollment()->create(['name' => 'Matrícula']);
        $books = ChargeConcept::factory()->books()->create(['name' => 'Libros']);
        $monthly = ChargeConcept::factory()->monthly()->create(['name' => 'Mensualidad']);
        $other = ChargeConcept::factory()->other()->create(['name' => 'Uniforme']);

        $make = fn (Enrollment $e, ChargeConcept $c, string $description, ?int $month = null) => Charge::factory()->create([
            'student_id' => $student->id, 'enrollment_id' => $e->id, 'charge_concept_id' => $c->id,
            'month' => $month, 'description' => $description, 'created_by' => $admin->id,
        ]);

        // Se crean en desorden a propósito.
        Charge::factory()->other()->create(['student_id' => $student->id, 'charge_concept_id' => $other->id, 'description' => 'Cobro sin matrícula B', 'created_by' => $admin->id]);
        $make($e2026, $monthly, 'D2026 mensualidad marzo', 3);
        $make($e2027, $monthly, 'D2027 mensualidad abril', 4);
        $make($e2026, $books, 'B2026 libros');
        $make($e2027, $monthly, 'C2027 mensualidad febrero', 2);
        $make($e2027, $books, 'B2027 libros');
        $make($e2027, $enrollment, 'A2027 matrícula');
        $make($e2026, $enrollment, 'A2026 matrícula');
        Charge::factory()->other()->create(['student_id' => $student->id, 'charge_concept_id' => $other->id, 'description' => 'Cobro sin matrícula A', 'created_by' => $admin->id]);

        $this->actingAs($admin)->get(route('students.account', $student))->assertOk()
            ->assertSeeInOrder([
                'A2027 matrícula', 'B2027 libros', 'C2027 mensualidad febrero', 'D2027 mensualidad abril',
                'A2026 matrícula', 'B2026 libros', 'D2026 mensualidad marzo',
                'Cobro sin matrícula B', 'Cobro sin matrícula A',
            ]);
    }

    public function test_total_is_exact_with_decimals_and_thousands(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '0.10']);
        Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '0.20']);

        $this->actingAs($admin)->get(route('students.account', $student))->assertOk()
            ->assertSee('Total cargado')
            ->assertSee('L 0.30');

        $other = Student::factory()->create();
        Charge::factory()->other()->create(['student_id' => $other->id, 'amount' => '1250.50']);
        Charge::factory()->other()->create(['student_id' => $other->id, 'amount' => '99999999.99']);
        Charge::factory()->other()->create(['student_id' => $other->id, 'amount' => '0.01']);

        $this->actingAs($admin)->get(route('students.account', $other))->assertOk()
            ->assertSee('L 1,250.50')
            ->assertSee('L 100,001,250.50');
    }

    public function test_voided_charges_are_excluded_from_the_total_and_listed_separately(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $voider = User::factory()->create(['name' => 'Ana Anuladora']);
        Charge::factory()->other()->create(['student_id' => $student->id, 'description' => 'Cobro vigente', 'amount' => '100.00']);
        Charge::factory()->other()->voided()->create([
            'student_id' => $student->id, 'description' => 'Cobro anulado', 'amount' => '700.00',
            'voided_by' => $voider->id, 'void_reason' => 'Monto equivocado', 'voided_at' => '2026-11-14 09:05:00',
        ]);

        $response = $this->actingAs($admin)->get(route('students.account', $student))->assertOk();

        $response->assertSee('Cargos anulados')
            ->assertSee('Cobro anulado')
            ->assertSee('L 700.00')
            ->assertSee('Ana Anuladora')
            ->assertSee('Monto equivocado')
            ->assertSee('14/11/2026')
            ->assertSeeInOrder(['Total cargado', 'L 100.00', 'Cargos anulados'])
            ->assertDontSee('L 800.00');
        $this->assertSame(1, substr_count($response->getContent(), route('charges.void.form', Charge::where('description', 'Cobro vigente')->firstOrFail()->id)));
        $this->assertStringNotContainsString(route('charges.void.form', Charge::where('description', 'Cobro anulado')->firstOrFail()->id), $response->getContent());
    }

    public function test_voided_section_is_hidden_when_there_are_none(): void
    {
        $admin = $this->administrator();
        $charge = Charge::factory()->other()->create();

        $this->actingAs($admin)->get(route('students.account', $charge->student))->assertOk()
            ->assertDontSee('Cargos anulados');
    }

    public function test_other_students_charges_are_not_shown(): void
    {
        $admin = $this->administrator();
        $mine = Charge::factory()->other()->create(['description' => 'Mío']);
        Charge::factory()->other()->create(['description' => 'Ajeno']);

        $this->actingAs($admin)->get(route('students.account', $mine->student))->assertOk()
            ->assertSee('Mío')
            ->assertDontSee('Ajeno');
    }

    public function test_shows_year_concept_and_payment_columns_without_overdue_marks(): void
    {
        $admin = $this->administrator();
        $s = $this->billingScenario();
        $this->actingAs($admin)->post(route('enrollments.charges.generate', $s['enrollment']));
        Charge::factory()->other()->create(['student_id' => $s['student']->id, 'description' => 'Sin matrícula']);

        $response = $this->actingAs($admin)->get(route('students.account', $s['student']))->assertOk()
            ->assertSee('Descripción')
            ->assertSee('Concepto')
            ->assertSee('Año')
            ->assertSee('Monto')
            ->assertSee('Mensualidad de febrero 2027')
            ->assertSee('2027')
            ->assertSee('—')
            ->assertSee('Pagado')
            ->assertSee('Pendiente')
            ->assertDontSee('vencid');

        $this->assertSame(13, substr_count($response->getContent(), '<tr data-charge'));
    }

    public function test_status_and_errors_are_displayed(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->withSession(['status' => 'Cobro registrado correctamente.'])
            ->get(route('students.account', $student))->assertSee('Cobro registrado correctamente.');
        $voided = Charge::factory()->other()->voided()->create(['student_id' => $student->id]);
        $this->actingAs($admin)->followingRedirects()
            ->patch(route('charges.void', $voided), ['void_reason' => 'Otra vez'])
            ->assertSee('El cargo ya está anulado.');
    }

    public function test_query_count_does_not_grow_with_the_number_of_charges(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $seed = function (int $count) use ($student): void {
            for ($i = 0; $i < $count; $i++) {
                Charge::factory()->monthly(2 + ($i % 10))->create([
                    'student_id' => $student->id,
                    'enrollment_id' => Enrollment::factory()->create(['student_id' => $student->id])->id,
                ]);
                Charge::factory()->other()->voided()->create(['student_id' => $student->id]);
            }
        };

        $seed(2);
        $this->actingAs($admin)->get(route('students.account', $student))->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('students.account', $student))->assertOk();
        $few = count(DB::getQueryLog());

        $seed(8);
        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('students.account', $student))->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }

    public function test_student_page_links_depend_on_permissions(): void
    {
        $s = $this->billingScenario();
        $withdrawn = Enrollment::factory()->withdrawn()->create(['student_id' => $s['student']->id]);

        $viewer = $this->userWith(['students.view', 'enrollments.view', 'charges.view']);
        $this->actingAs($viewer)->get(route('students.show', $s['student']))->assertOk()
            ->assertSee('Estado de cuenta')
            ->assertSee(route('students.account', $s['student']), false)
            ->assertDontSee('Generar cargos');

        $creator = $this->userWith(['students.view', 'enrollments.view', 'charges.create']);
        $response = $this->actingAs($creator)->get(route('students.show', $s['student']))->assertOk()
            ->assertDontSee('Estado de cuenta')
            ->assertSee('Generar cargos')
            ->assertSee(route('enrollments.charges.preview', $s['enrollment']), false)
            ->assertDontSee(route('enrollments.charges.preview', $withdrawn), false);
        $this->assertSame(1, substr_count($response->getContent(), 'Generar cargos'));

        $plain = $this->userWith(['students.view', 'enrollments.view']);
        $this->actingAs($plain)->get(route('students.show', $s['student']))->assertOk()
            ->assertDontSee('Estado de cuenta')
            ->assertDontSee('Generar cargos');
    }

    public function test_charged_records_cannot_be_deleted_from_the_account_routes(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->delete("/students/{$student->id}/account")->assertStatus(405);
    }

    public function test_each_charge_shows_paid_and_pending_and_the_totals_are_exact(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $a = Charge::factory()->other()->create(['student_id' => $student->id, 'description' => 'Cobro A', 'amount' => '1000.10']);
        $b = Charge::factory()->other()->create(['student_id' => $student->id, 'description' => 'Cobro B', 'amount' => '200.20']);
        Receipt::factory()->paying([[$a, '0.10'], [$b, '200.20']])->create();
        Receipt::factory()->paying([[$a, '300.00']])->create();

        $response = $this->actingAs($admin)->get(route('students.account', $student))->assertOk()
            ->assertSeeInOrder(['Total cargado', 'L 1,200.30'])
            ->assertSeeInOrder(['Total pagado', 'L 500.30'])
            ->assertSeeInOrder(['Total pendiente', 'L 700.00']);

        $html = $response->getContent();
        preg_match('/<tr data-charge="'.$a->id.'">(.*?)<\/tr>/s', $html, $rowA);
        preg_match('/<tr data-charge="'.$b->id.'">(.*?)<\/tr>/s', $html, $rowB);
        $this->assertStringContainsString('L 1,000.10', $rowA[1]);
        $this->assertStringContainsString('L 300.10', $rowA[1]);
        $this->assertStringContainsString('L 700.00', $rowA[1]);
        $this->assertStringContainsString('L 200.20', $rowB[1]);
        $this->assertStringContainsString('L 0.00', $rowB[1]);
    }

    public function test_payments_of_voided_receipts_do_not_count(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '400.00']);
        Receipt::factory()->voided()->paying([[$charge, '400.00']])->create();
        Receipt::factory()->paying([[$charge, '100.00']])->create();

        $this->actingAs($admin)->get(route('students.account', $student))->assertOk()
            ->assertSeeInOrder(['Total cargado', 'L 400.00', 'Total pagado', 'L 100.00', 'Total pendiente', 'L 300.00']);
    }

    public function test_a_voided_charge_has_no_pending_and_does_not_count_in_the_totals(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $charge = Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '400.00']);
        Charge::factory()->other()->voided()->create(['student_id' => $student->id, 'amount' => '900.00']);

        $this->actingAs($admin)->get(route('students.account', $student))->assertOk()
            ->assertSeeInOrder(['Total cargado', 'L 400.00', 'Total pagado', 'L 0.00', 'Total pendiente', 'L 400.00']);
        $this->assertNotNull($charge);
    }

    public function test_empty_account_shows_zero_totals(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->get(route('students.account', $student))->assertOk()
            ->assertSeeInOrder(['Total cargado', 'L 0.00', 'Total pagado', 'L 0.00', 'Total pendiente', 'L 0.00']);
    }

    public function test_query_count_does_not_grow_with_payments_and_receipts(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $seed = function (int $count) use ($student): void {
            for ($i = 0; $i < $count; $i++) {
                $charge = Charge::factory()->other()->create(['student_id' => $student->id, 'amount' => '100.00']);
                Receipt::factory()->paying([[$charge, '10.00']])->create();
                Receipt::factory()->voided()->paying([[$charge, '5.00']])->create();
            }
        };

        $seed(2);
        $this->actingAs($admin)->get(route('students.account', $student))->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('students.account', $student))->assertOk();
        $few = count(DB::getQueryLog());

        $seed(8);
        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('students.account', $student))->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }
}
