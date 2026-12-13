<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StudentManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    public function test_list_offers_only_the_payment_action_per_row_and_only_with_permission(): void
    {
        $student = Student::factory()->create();
        $paymentLink = 'href="'.route('students.payments.create', $student).'"';
        $removedLinks = [
            'href="'.route('enrollments.create', $student).'"',
            'href="'.route('students.account', $student).'"',
        ];

        $response = $this->actingAs($this->administrator())->get('/students')->assertOk()
            ->assertSee($paymentLink, false);

        foreach ($removedLinks as $link) {
            $response->assertDontSee($link, false);
        }

        $viewer = User::factory()->create()->givePermissionTo('students.view');
        $this->actingAs($viewer)->get('/students')->assertOk()->assertDontSee($paymentLink, false);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/students')->assertRedirect('/login');
    }

    public function test_cashier_and_director_cannot_list_students(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {
            $this->actingAs($user)->get('/students')->assertForbidden();
        }
    }

    public function test_inactive_account_cannot_access_students(): void
    {
        $admin = $this->administrator();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->get('/students')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_administrator_can_see_the_list_with_formatted_dni_and_escaped_output(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['first_names' => '<b>Ana</b>', 'last_names' => 'Pérez', 'dni' => '0601199001234', 'phone' => '9999-0000']);
        Student::factory()->withoutDni()->create(['last_names' => 'Zelaya']);

        $this->actingAs($admin)->get('/students')->assertOk()
            ->assertSee('Estudiantes | Tesorería IHER')
            ->assertSee('0601-1990-01234')
            ->assertSee('Sin DNI')
            ->assertSee('9999-0000')
            ->assertSee('&lt;b&gt;Ana&lt;/b&gt;', false)
            ->assertDontSee('<b>Ana</b>', false);
    }

    public function test_students_are_ordered_by_last_names_then_first_names(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['last_names' => 'Zelaya', 'first_names' => 'Ana']);
        Student::factory()->create(['last_names' => 'Alvarez', 'first_names' => 'Luis']);
        Student::factory()->create(['last_names' => 'Alvarez', 'first_names' => 'Carlos']);

        $this->actingAs($admin)->get('/students')->assertOk()
            ->assertSeeInOrder(['Carlos', 'Luis', 'Ana']);
    }

    public function test_list_is_paginated_by_twenty_and_keeps_the_search(): void
    {
        $admin = $this->administrator();
        Student::factory()->count(25)->create(['last_names' => 'Mejia']);

        $first = $this->actingAs($admin)->get('/students');
        $this->assertCount(20, $first->viewData('students'));
        $first->assertSee('Página 1 de 2');

        $second = $this->actingAs($admin)->get('/students?search=Mejia&page=2');
        $this->assertCount(5, $second->viewData('students'));
        $this->actingAs($admin)->get('/students?search=Mejia')->assertSee('search=Mejia', false);
    }

    public function test_search_by_first_name_and_last_name(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera']);
        Student::factory()->create(['first_names' => 'Pedro', 'last_names' => 'Sanchez']);

        $this->actingAs($admin)->get('/students?search=elen')->assertSee('Cruz Rivera')->assertDontSee('Sanchez');
        $this->actingAs($admin)->get('/students?search=sanch')->assertSee('Sanchez')->assertDontSee('Cruz Rivera');
    }

    public function test_search_by_full_name_in_either_order(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera']);
        Student::factory()->create(['first_names' => 'Pedro', 'last_names' => 'Sanchez']);

        $this->actingAs($admin)->get('/students?search=Elena Cruz')->assertSee('Cruz Rivera')->assertDontSee('Sanchez');
        $this->actingAs($admin)->get('/students?search=Rivera Marta')->assertSee('Cruz Rivera')->assertDontSee('Sanchez');
    }

    public function test_search_by_dni_with_and_without_hyphens(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['dni' => '0601199001234', 'last_names' => 'Encontrado']);
        Student::factory()->create(['dni' => '0801200005678', 'last_names' => 'Otro']);

        foreach (['0601-1990-01234', '0601199001234', '1990-0123'] as $term) {
            $this->actingAs($admin)->get('/students?search='.$term)->assertSee('Encontrado')->assertDontSee('Otro');
        }
    }

    public function test_search_mixing_text_and_digits_does_not_match_by_dni(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['first_names' => 'Ana', 'last_names' => 'Cruz 2', 'dni' => '0601199001234']);
        Student::factory()->create(['first_names' => 'Pedro', 'last_names' => 'Sanchez', 'dni' => '0801200005628']);
        Student::factory()->create(['first_names' => 'Luis', 'last_names' => 'Mejia', 'dni' => '0501200002222']);

        $this->actingAs($admin)->get('/students?search=Cruz 2')->assertSee('Cruz 2')
            ->assertDontSee('Sanchez')->assertDontSee('Mejia');
    }

    public function test_search_collapses_repeated_spaces(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera']);
        Student::factory()->create(['first_names' => 'Pedro', 'last_names' => 'Sanchez']);

        $this->actingAs($admin)->get('/students?search='.urlencode('Elena  Cruz'))
            ->assertSee('Cruz Rivera')->assertDontSee('Sanchez');
    }

    public function test_search_escapes_like_wildcards(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['last_names' => 'Lopez']);
        Student::factory()->create(['last_names' => '100%_Real']);

        $this->actingAs($admin)->get('/students?search=%25')->assertSee('100%_Real')->assertDontSee('Lopez');
        $this->actingAs($admin)->get('/students?search=_')->assertSee('100%_Real')->assertDontSee('Lopez');
    }

    public function test_search_without_results_shows_message(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['last_names' => 'Lopez']);

        $this->actingAs($admin)->get('/students?search=inexistente')->assertOk()
            ->assertSee('No se encontraron estudiantes.');
    }

    public function test_search_must_be_a_short_string(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/students?search='.str_repeat('a', 101))->assertSessionHasErrors('search');
        $this->actingAs($admin)->get('/students?search[]=a')->assertSessionHasErrors('search');
    }

    public function test_dni_helpers(): void
    {
        $this->assertSame('0601199001234', Student::normalizeDni('0601-1990-01234'));
        $this->assertSame('0601-1990-01234', (new Student(['dni' => '0601199001234']))->formatted_dni);
        $this->assertNull((new Student)->formatted_dni);
    }

    public function test_dashboard_shows_students_link_only_with_permission(): void
    {
        $admin = $this->administrator();
        $cashier = User::factory()->create()->givePermissionTo('dashboard.view');

        $this->actingAs($admin)->get('/panel')->assertSee(route('students.index'), false);
        $this->actingAs($cashier)->get('/panel')->assertOk()->assertDontSee(route('students.index'), false);
    }

    /**
     * @return array{Student, Student, Student, Student, AcademicYear, AcademicYear, Grade, Grade}
     */
    private function enrolledStudents(): array
    {
        $year2026 = AcademicYear::factory()->create(['year' => 2026]);
        $year2027 = AcademicYear::factory()->inactive()->create(['year' => 2027]);
        $first = Grade::factory()->create(['name' => 'Primero']);
        $second = Grade::factory()->inactive()->create(['name' => 'Segundo']);

        $ana = Student::factory()->create(['first_names' => 'Ana', 'last_names' => 'Alvarado']);
        $beto = Student::factory()->create(['first_names' => 'Beto', 'last_names' => 'Banegas']);
        $carla = Student::factory()->create(['first_names' => 'Carla', 'last_names' => 'Cruz']);
        $nadia = Student::factory()->create(['first_names' => 'Nadia', 'last_names' => 'Nunez']);

        Enrollment::factory()->for($ana)->create(['academic_year_id' => $year2026->id, 'grade_id' => $first->id]);
        Enrollment::factory()->for($beto)->create(['academic_year_id' => $year2026->id, 'grade_id' => $second->id]);
        Enrollment::factory()->for($carla)->create(['academic_year_id' => $year2027->id, 'grade_id' => $first->id]);
        Enrollment::factory()->for($carla)->create(['academic_year_id' => $year2026->id, 'grade_id' => $second->id]);

        return [$ana, $beto, $carla, $nadia, $year2026, $year2027, $first, $second];
    }

    public function test_list_can_be_filtered_by_academic_year(): void
    {
        $admin = $this->administrator();
        [, , , , $year2026, $year2027] = $this->enrolledStudents();

        $this->actingAs($admin)->get('/students?academic_year_id='.$year2026->id)->assertOk()
            ->assertSee('Alvarado')->assertSee('Banegas')->assertSee('Cruz')->assertDontSee('Nunez');
        $this->actingAs($admin)->get('/students?academic_year_id='.$year2027->id)->assertOk()
            ->assertSee('Cruz')->assertDontSee('Alvarado')->assertDontSee('Banegas')->assertDontSee('Nunez');
    }

    public function test_list_can_be_filtered_by_grade(): void
    {
        $admin = $this->administrator();
        [, , , , , , $first, $second] = $this->enrolledStudents();

        $this->actingAs($admin)->get('/students?grade_id='.$first->id)->assertOk()
            ->assertSee('Alvarado')->assertSee('Cruz')->assertDontSee('Banegas')->assertDontSee('Nunez');
        $this->actingAs($admin)->get('/students?grade_id='.$second->id)->assertOk()
            ->assertSee('Banegas')->assertSee('Cruz')->assertDontSee('Alvarado');
    }

    public function test_year_and_grade_filters_must_match_in_the_same_enrollment(): void
    {
        $admin = $this->administrator();
        [, , , , $year2026, $year2027, $first, $second] = $this->enrolledStudents();

        $this->actingAs($admin)->get("/students?academic_year_id={$year2027->id}&grade_id={$first->id}")->assertOk()
            ->assertSee('Cruz')->assertDontSee('Alvarado');
        $this->actingAs($admin)->get("/students?academic_year_id={$year2027->id}&grade_id={$second->id}")->assertOk()
            ->assertSee('No se encontraron estudiantes.')->assertDontSee('Cruz');
        $this->actingAs($admin)->get("/students?academic_year_id={$year2026->id}&grade_id={$second->id}")->assertOk()
            ->assertSee('Banegas')->assertSee('Cruz')->assertDontSee('Alvarado');
    }

    public function test_filters_combine_with_search_and_are_kept_in_pagination(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->create();
        $grade = Grade::factory()->create();
        Student::factory()->count(25)->create(['last_names' => 'Zapata'])->each(
            fn (Student $student) => Enrollment::factory()->for($student)->create(['academic_year_id' => $year->id, 'grade_id' => $grade->id])
        );
        $other = Student::factory()->create(['first_names' => 'Solitario', 'last_names' => 'Zapata']);

        $response = $this->actingAs($admin)->get("/students?search=Zapata&academic_year_id={$year->id}&grade_id={$grade->id}")->assertOk();
        $response->assertSee('Página 1 de 2');
        $response->assertSee('academic_year_id='.$year->id, false);
        $response->assertSee('grade_id='.$grade->id, false);
        $response->assertSee('search=Zapata', false);
        $this->assertCount(20, $response->viewData('students'));
        $this->assertSame(25, $response->viewData('students')->total());

        $this->actingAs($admin)->get("/students?search=Zapata&academic_year_id={$year->id}&grade_id={$grade->id}&page=2")
            ->assertOk()->assertSee('Página 2 de 2');

        $this->actingAs($admin)->get("/students?search=Solitario&academic_year_id={$year->id}")->assertOk()
            ->assertSee('No se encontraron estudiantes.');
        $this->assertNotNull($other);
    }

    public function test_filters_are_validated(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get('/students?academic_year_id=999999')->assertSessionHasErrors('academic_year_id');
        $this->actingAs($admin)->get('/students?grade_id=999999')->assertSessionHasErrors('grade_id');
        $this->actingAs($admin)->get('/students?grade_id=abc')->assertSessionHasErrors('grade_id');
        $this->actingAs($admin)->get('/students?academic_year_id[]=1')->assertSessionHasErrors('academic_year_id');
        $this->actingAs($admin)->get('/students?academic_year_id=&grade_id=')->assertOk()->assertSessionHasNoErrors();
    }

    public function test_filter_selects_list_every_year_and_grade_and_mark_the_selection(): void
    {
        $admin = $this->administrator();
        [, , , , $year2026, , , $second] = $this->enrolledStudents();

        $this->actingAs($admin)->get('/students?academic_year_id='.$year2026->id.'&grade_id='.$second->id)->assertOk()
            ->assertSee('<select id="academic_year_id"', false)
            ->assertSee('<select id="grade_id"', false)
            ->assertSee('Todos')
            ->assertSee('2027')
            ->assertSee('Segundo')
            ->assertSee('value="'.$year2026->id.'" selected', false)
            ->assertSee('value="'.$second->id.'" selected', false);
    }

    public function test_filters_and_selects_are_ignored_without_enrollments_view(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->givePermissionTo('students.view');
        [, , , , , $year2027] = $this->enrolledStudents();

        $this->actingAs($user)->get('/students?academic_year_id='.$year2027->id)->assertOk()
            ->assertSee('Alvarado')->assertSee('Banegas')->assertSee('Cruz')->assertSee('Nunez')
            ->assertDontSee('<select id="academic_year_id"', false)
            ->assertDontSee('<select id="grade_id"', false);
        $this->actingAs($user)->get('/students?academic_year_id=999999&grade_id=abc')->assertOk()
            ->assertSessionHasNoErrors()->assertSee('Nunez');
    }
}
