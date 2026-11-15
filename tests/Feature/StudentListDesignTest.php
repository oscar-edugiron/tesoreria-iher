<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentListDesignTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    /**
     * Tres estudiantes: uno matriculado, uno solo retirado y uno sin matrículas.
     *
     * @return array{Student, Student, Student}
     */
    private function mixedStudents(): array
    {
        $enrolled = Student::factory()->create(['first_names' => 'Marta', 'last_names' => 'Alvarado']);
        $withdrawn = Student::factory()->create(['first_names' => 'Beto', 'last_names' => 'Banegas']);
        $none = Student::factory()->create(['first_names' => 'Nadia', 'last_names' => 'Nunez']);

        Enrollment::factory()->for($enrolled)->create();
        Enrollment::factory()->for($withdrawn)->withdrawn()->create();

        return [$enrolled, $withdrawn, $none];
    }

    public function test_statistics_count_total_enrolled_and_without_active_enrollment(): void
    {
        $this->mixedStudents();
        $student = Student::factory()->create();
        Enrollment::factory()->for($student)->withdrawn()->create();
        Enrollment::factory()->for($student)->create(['academic_year_id' => AcademicYear::factory()->create()->id]);

        $response = $this->actingAs($this->administrator())->get('/students')->assertOk();

        $this->assertSame(['total' => 4, 'enrolled' => 2, 'withoutEnrollment' => 2], $response->viewData('statistics'));
        $response->assertSee('Total de estudiantes')->assertSee('Matriculados')->assertSee('Sin matrícula activa');
    }

    public function test_student_with_several_enrollments_is_counted_once(): void
    {
        $student = Student::factory()->create();
        Enrollment::factory()->count(3)->for($student)->create();

        $response = $this->actingAs($this->administrator())->get('/students')->assertOk();

        $this->assertSame(['total' => 1, 'enrolled' => 1, 'withoutEnrollment' => 0], $response->viewData('statistics'));
    }

    public function test_statistics_do_not_change_with_search_filters_or_page(): void
    {
        $this->mixedStudents();
        $admin = $this->administrator();
        $expected = ['total' => 3, 'enrolled' => 1, 'withoutEnrollment' => 2];

        foreach (['/students?search=Alvarado', '/students?search=inexistente', '/students?page=2'] as $url) {
            $this->assertSame($expected, $this->actingAs($admin)->get($url)->assertOk()->viewData('statistics'), $url);
        }

        $year = Enrollment::query()->first()->academic_year_id;
        $this->assertSame($expected, $this->actingAs($admin)->get('/students?academic_year_id='.$year)->viewData('statistics'));
    }

    public function test_enrollment_statistics_and_status_column_are_hidden_without_enrollments_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->mixedStudents();
        $viewer = User::factory()->create()->givePermissionTo('students.view');

        $response = $this->actingAs($viewer)->get('/students')->assertOk();

        $response->assertSee('Total de estudiantes')
            ->assertDontSee('Matriculados')
            ->assertDontSee('Sin matrícula activa')
            ->assertDontSee('<th>Estado</th>', false)
            ->assertDontSee('Sin matrícula')
            ->assertDontSee('insignia-verde', false);
        $this->assertSame(3, $response->viewData('statistics')['total']);
    }

    public function test_each_row_shows_the_enrollment_badge(): void
    {
        $this->mixedStudents();

        $response = $this->actingAs($this->administrator())->get('/students')->assertOk();

        $response->assertSee('<th>Estado</th>', false)
            ->assertSeeInOrder(['Alvarado', 'insignia insignia-verde', 'Matriculado', 'Banegas', 'insignia insignia-gris', 'Sin matrícula', 'Nunez', 'insignia insignia-gris', 'Sin matrícula'], false);
    }

    public function test_listing_does_not_run_one_query_per_student(): void
    {
        $admin = $this->administrator();
        Student::factory()->count(2)->create()->each(fn (Student $student) => Enrollment::factory()->for($student)->create());

        $this->actingAs($admin)->get('/students')->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get('/students')->assertOk();
        $few = count(DB::getQueryLog());

        Student::factory()->count(15)->create()->each(fn (Student $student) => Enrollment::factory()->for($student)->create());
        DB::flushQueryLog();
        $this->actingAs($admin)->get('/students')->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }

    public function test_row_numbers_continue_across_pages(): void
    {
        $admin = $this->administrator();
        Student::factory()->count(25)->create();

        $first = $this->actingAs($admin)->get('/students')->assertOk();
        $this->assertSame(1, $first->viewData('students')->firstItem());
        $first->assertSee('<td>1</td>', false)->assertSee('<td>20</td>', false)->assertDontSee('<td>21</td>', false)
            ->assertSee('Mostrando 1 a 20 de 25 estudiantes');

        $this->actingAs($admin)->get('/students?page=2')->assertOk()
            ->assertSee('<td>21</td>', false)->assertSee('<td>25</td>', false)
            ->assertDontSee('<td>1</td>', false)->assertDontSee('<td>26</td>', false)
            ->assertSee('Mostrando 21 a 25 de 25 estudiantes');
    }

    public function test_full_name_column_joins_first_and_last_names_keeping_the_order_by_last_names(): void
    {
        Student::factory()->create(['first_names' => 'Zoila', 'last_names' => 'Alvarez']);
        Student::factory()->create(['first_names' => 'Aldo', 'last_names' => 'Zelaya']);

        $this->actingAs($this->administrator())->get('/students')->assertOk()
            ->assertSeeInOrder(['Zoila Alvarez', 'Aldo Zelaya']);
    }

    public function test_row_only_offers_view_edit_and_collect_actions(): void
    {
        $student = Student::factory()->create();
        $enrollLink = 'href="'.route('enrollments.create', $student).'"';
        $accountLink = 'href="'.route('students.account', $student).'"';

        $this->actingAs($this->administrator())->get('/students')->assertOk()
            ->assertSee('href="'.route('students.show', $student).'"', false)
            ->assertSee('href="'.route('students.edit', $student).'"', false)
            ->assertSee('href="'.route('students.payments.create', $student).'"', false)
            ->assertDontSee($enrollLink, false)
            ->assertDontSee($accountLink, false)
            ->assertDontSee('Matricular')
            ->assertDontSee('Estado de cuenta');
    }

    public function test_row_actions_depend_on_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $student = Student::factory()->create();
        $edit = 'href="'.route('students.edit', $student).'"';
        $collect = 'href="'.route('students.payments.create', $student).'"';

        $viewer = User::factory()->create()->givePermissionTo('students.view');
        $this->actingAs($viewer)->get('/students')->assertOk()
            ->assertSee('href="'.route('students.show', $student).'"', false)
            ->assertDontSee($edit, false)
            ->assertDontSee($collect, false);

        $cashier = User::factory()->create()->givePermissionTo(['students.view', 'payments.create']);
        $this->actingAs($cashier)->get('/students')->assertOk()
            ->assertSee($collect, false)
            ->assertDontSee($edit, false);
    }

    public function test_register_button_is_shown_only_with_create_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->actingAs($this->administrator())->get('/students')->assertSee('Registrar estudiante')
            ->assertSee('href="'.route('students.create').'"', false);

        $viewer = User::factory()->create()->givePermissionTo('students.view');
        $this->actingAs($viewer)->get('/students')->assertDontSee('Registrar estudiante');
    }

    public function test_page_has_a_single_heading_and_the_subtitle(): void
    {
        $response = $this->actingAs($this->administrator())->get('/students')->assertOk()
            ->assertSee('Gestione el registro de estudiantes del IHER.');

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
    }

    public function test_student_page_shows_the_status_as_a_badge(): void
    {
        $student = Student::factory()->create();
        Enrollment::factory()->for($student)->create();
        Enrollment::factory()->for($student)->withdrawn()->create();

        $this->actingAs($this->administrator())->get(route('students.show', $student))->assertOk()
            ->assertSee('insignia insignia-verde', false)
            ->assertSee('insignia insignia-gris', false)
            ->assertSee('Datos personales')
            ->assertSee('Volver a estudiantes');
    }
}
