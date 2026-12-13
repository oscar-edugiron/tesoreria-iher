<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Enrollment;
use App\Models\EnrollmentProposal;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnrollmentManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->givePermissionTo($permissions);
    }

    /**
     * Datos completos y válidos; cada llamada crea sus propios catálogos activos.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validData(array $overrides = []): array
    {
        // La carrera solo es válida en un grado que la exige y la ofrece (especificación 10).
        $grade = Grade::factory()->requiringCareer()->create();
        $career = Career::factory()->offeredIn([$grade])->create();

        return array_merge([
            'academic_year_id' => AcademicYear::factory()->create()->id,
            'grade_id' => $grade->id,
            'career_id' => $career->id,
            'shift_id' => Shift::factory()->create()->id,
            'section_id' => Section::factory()->create()->id,
            'enrolled_on' => now()->toDateString(),
        ], $overrides);
    }

    /**
     * @return list<array{string, string}>
     */
    private function everyRoute(Student $student, Enrollment $enrollment): array
    {
        return [
            ['get', "/students/{$student->id}/enrollments/create"],
            ['post', "/students/{$student->id}/enrollments"],
            ['get', "/enrollments/{$enrollment->id}/edit"],
            ['put', "/enrollments/{$enrollment->id}"],
            ['get', "/enrollments/{$enrollment->id}/withdraw"],
            ['patch', "/enrollments/{$enrollment->id}/withdraw"],
            ['get', "/enrollments/{$enrollment->id}/reenter"],
            ['patch', "/enrollments/{$enrollment->id}/reenter"],
        ];
    }

    public function test_guest_is_redirected_to_login_on_every_route(): void
    {
        $enrollment = Enrollment::factory()->create();

        foreach ($this->everyRoute($enrollment->student, $enrollment) as [$method, $url]) {
            $this->{$method}($url)->assertRedirect('/login');
        }

        $this->assertSame(0, Enrollment::where('id', '!=', $enrollment->id)->count());
    }

    public function test_director_and_cashier_get_403_on_every_route(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $enrollment = Enrollment::factory()->create();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            foreach ($this->everyRoute($enrollment->student, $enrollment) as [$method, $url]) {
                $this->actingAs($user)->{$method}($url, $this->validData())->assertForbidden();
            }
        }

        $this->assertSame(1, Enrollment::count());
    }

    public function test_user_with_only_view_permission_sees_history_but_cannot_change_it(): void
    {
        $user = $this->userWith(['students.view', 'enrollments.view']);
        $enrollment = Enrollment::factory()->create();
        $original = $enrollment->only(['grade_id', 'status']);

        $this->actingAs($user)->get(route('students.show', $enrollment->student))->assertOk()
            ->assertSee('Matrículas')
            ->assertSee((string) $enrollment->academicYear->year)
            ->assertDontSee(route('enrollments.edit', $enrollment), false)
            ->assertDontSee(route('enrollments.withdraw.form', $enrollment), false)
            ->assertDontSee(route('enrollments.create', $enrollment->student), false);

        foreach ($this->everyRoute($enrollment->student, $enrollment) as [$method, $url]) {
            $this->actingAs($user)->{$method}($url, $this->validData())->assertForbidden();
        }

        $this->assertSame(1, Enrollment::count());
        $this->assertSame($original, $enrollment->fresh()->only(['grade_id', 'status']));
    }

    public function test_user_without_enrollments_view_does_not_see_the_section(): void
    {
        $user = $this->userWith(['students.view']);
        $enrollment = Enrollment::factory()->create();

        $this->actingAs($user)->get(route('students.show', $enrollment->student))->assertOk()
            ->assertDontSee('Matrículas')
            ->assertDontSee('Sin matrículas registradas.')
            ->assertDontSee((string) $enrollment->academicYear->year);
    }

    public function test_inactive_account_cannot_enroll(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData())->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(0, Enrollment::count());
    }

    public function test_create_form_lists_only_active_items_in_order_and_preloads_today(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['first_names' => 'Ana Lucía', 'last_names' => 'Pérez', 'dni' => '0601199001234']);
        AcademicYear::factory()->create(['year' => 2026]);
        AcademicYear::factory()->create(['year' => 2028]);
        AcademicYear::factory()->inactive()->create(['year' => 2031]);
        Grade::factory()->create(['name' => 'Segundo', 'sort_order' => 2]);
        Grade::factory()->create(['name' => 'Primero', 'sort_order' => 1]);
        Grade::factory()->inactive()->create(['name' => 'Grado inactivo']);
        Career::factory()->inactive()->create(['name' => 'Carrera inactiva']);

        $this->actingAs($admin)->get(route('enrollments.create', $student))->assertOk()
            ->assertSee('Matricular estudiante | Tesorería IHER')
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee('Ana Lucía Pérez')
            ->assertSee('0601-1990-01234')
            ->assertSeeInOrder(['2028', '2026'])
            ->assertSeeInOrder(['Primero', 'Segundo'])
            ->assertDontSee('2031')
            ->assertDontSee('Grado inactivo')
            ->assertDontSee('Carrera inactiva')
            ->assertSee('Sin carrera')
            ->assertSee('Sin jornada')
            ->assertSee('Sin sección')
            ->assertSee('value="'.now()->toDateString().'"', false)
            ->assertSee(route('students.show', $student), false);
    }

    public function test_create_form_warns_when_there_are_no_active_years_or_grades(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        AcademicYear::factory()->inactive()->create();

        $this->actingAs($admin)->get(route('enrollments.create', $student))->assertOk()
            ->assertSee('No hay años académicos activos')
            ->assertSee('No hay grados activos')
            ->assertDontSee('<select id="academic_year_id"', false)
            ->assertDontSee('<select id="grade_id"', false);
    }

    public function test_administrator_can_enroll_with_every_field(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $data = $this->validData(['enrolled_on' => now()->subDays(3)->toDateString()]);

        $this->actingAs($admin)->post(route('enrollments.store', $student), $data)
            ->assertRedirect(route('students.show', $student))
            ->assertSessionHas('status', 'Matrícula registrada correctamente.');

        $enrollment = Enrollment::sole();
        $this->assertSame($student->id, $enrollment->student_id);
        $this->assertSame($data['academic_year_id'], $enrollment->academic_year_id);
        $this->assertSame($data['grade_id'], $enrollment->grade_id);
        $this->assertSame($data['career_id'], $enrollment->career_id);
        $this->assertSame($data['shift_id'], $enrollment->shift_id);
        $this->assertSame($data['section_id'], $enrollment->section_id);
        $this->assertSame($data['enrolled_on'], $enrollment->enrolled_on->toDateString());
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);
        $this->assertNull($enrollment->withdrawn_on);
        $this->assertNull($enrollment->withdrawal_reason);
    }

    public function test_administrator_can_enroll_with_only_required_fields(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $data = [
            'academic_year_id' => AcademicYear::factory()->create()->id,
            'grade_id' => Grade::factory()->create()->id,
            'career_id' => '',
            'shift_id' => '',
            'section_id' => '',
            'enrolled_on' => now()->toDateString(),
        ];

        $this->actingAs($admin)->post(route('enrollments.store', $student), $data)
            ->assertRedirect(route('students.show', $student));

        $enrollment = Enrollment::sole();
        $this->assertNull($enrollment->career_id);
        $this->assertNull($enrollment->shift_id);
        $this->assertNull($enrollment->section_id);
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);

        $other = Student::factory()->create();
        $this->actingAs($admin)->post(route('enrollments.store', $other), [
            'academic_year_id' => $data['academic_year_id'],
            'grade_id' => $data['grade_id'],
            'enrolled_on' => now()->toDateString(),
        ])->assertRedirect(route('students.show', $other));
        $this->assertNull($other->enrollments()->sole()->career_id);
    }

    public function test_required_fields_are_validated_with_spanish_messages(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->post(route('enrollments.store', $student), [])
            ->assertSessionHasErrors([
                'academic_year_id' => 'Seleccione el año académico.',
                'grade_id' => 'Seleccione el grado.',
                'enrolled_on' => 'Ingrese la fecha de matrícula.',
            ]);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_nonexistent_and_inactive_ids_are_rejected(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $models = [
            'academic_year_id' => AcademicYear::class,
            'grade_id' => Grade::class,
            'career_id' => Career::class,
            'shift_id' => Shift::class,
            'section_id' => Section::class,
        ];

        foreach ($models as $field => $model) {
            $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData([$field => 999999]))
                ->assertSessionHasErrors($field);
            $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData([$field => $model::factory()->inactive()->create()->id]))
                ->assertSessionHasErrors($field);
            $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData([$field => 'abc']))
                ->assertSessionHasErrors($field);
        }

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData(['grade_id' => 999999]))
            ->assertSessionHasErrors(['grade_id' => 'Seleccione un grado válido.']);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_future_and_invalid_dates_are_rejected(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData(['enrolled_on' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors(['enrolled_on' => 'La fecha de matrícula no puede ser futura.']);
        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData(['enrolled_on' => 'no es fecha']))
            ->assertSessionHasErrors(['enrolled_on' => 'Ingrese una fecha de matrícula válida.']);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_input_is_kept_after_a_validation_error(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $data = $this->validData(['enrolled_on' => now()->addDays(2)->toDateString()]);

        $this->actingAs($admin)->from(route('enrollments.create', $student))->followingRedirects()
            ->post(route('enrollments.store', $student), $data)
            ->assertOk()
            ->assertSee('value="'.$data['enrolled_on'].'"', false)
            ->assertSee('value="'.$data['grade_id'].'" selected', false)
            ->assertSee('La fecha de matrícula no puede ser futura.');
    }

    public function test_second_enrollment_in_the_same_year_is_rejected_but_another_year_is_allowed(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $existing = Enrollment::factory()->for($student)->create();

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData(['academic_year_id' => $existing->academic_year_id]))
            ->assertSessionHasErrors(['academic_year_id' => 'El estudiante ya tiene una matrícula en este año académico.']);
        $this->assertSame(1, Enrollment::count());

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData())
            ->assertRedirect(route('students.show', $student));
        $this->assertSame(2, $student->enrollments()->count());

        $otherStudent = Student::factory()->create();
        $this->actingAs($admin)->post(route('enrollments.store', $otherStudent), $this->validData(['academic_year_id' => $existing->academic_year_id]))
            ->assertRedirect(route('students.show', $otherStudent));
    }

    public function test_a_withdrawn_enrollment_still_blocks_a_second_one_in_the_same_year(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $existing = Enrollment::factory()->for($student)->withdrawn()->create();

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData(['academic_year_id' => $existing->academic_year_id]))
            ->assertSessionHasErrors('academic_year_id');
        $this->assertSame(1, Enrollment::count());
    }

    public function test_simultaneous_duplicate_enrollment_returns_a_validation_error_instead_of_a_500(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $data = $this->validData();

        Enrollment::creating(function (Enrollment $enrollment) use ($student, $data): void {
            DB::table('enrollments')->insert([
                'student_id' => $student->id,
                'academic_year_id' => $data['academic_year_id'],
                'grade_id' => $data['grade_id'],
                'enrolled_on' => now()->toDateString(),
                'status' => 'Matriculado',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $this->actingAs($admin)->post(route('enrollments.store', $student), $data)
                ->assertSessionHasErrors(['academic_year_id' => 'El estudiante ya tiene una matrícula en este año académico.']);
        } finally {
            Enrollment::flushEventListeners();
        }

        $this->assertSame(1, Enrollment::count());
    }

    public function test_edit_form_shows_current_values_and_keeps_an_inactive_assigned_item(): void
    {
        $admin = $this->administrator();
        $grade = Grade::factory()->inactive()->create(['name' => 'Grado antiguo']);
        $career = Career::factory()->create(['name' => 'Carrera vigente']);
        $enrollment = Enrollment::factory()->create(['grade_id' => $grade->id, 'career_id' => $career->id]);
        Section::factory()->inactive()->create(['name' => 'Sección ajena inactiva']);
        Grade::factory()->inactive()->create(['name' => 'Grado ajeno inactivo']);

        $this->actingAs($admin)->get(route('enrollments.edit', $enrollment))->assertOk()
            ->assertSee('Corregir matrícula | Tesorería IHER')
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee($enrollment->student->first_names)
            ->assertSee($enrollment->student->formatted_dni)
            ->assertSee('Grado antiguo (inactivo)')
            ->assertDontSee('Grado ajeno inactivo')
            ->assertDontSee('Sección ajena inactiva')
            ->assertSee('value="'.$grade->id.'" selected', false)
            ->assertSee('value="'.$career->id.'" selected', false)
            ->assertSee('value="'.$enrollment->enrolled_on->toDateString().'"', false)
            ->assertSee(route('students.show', $enrollment->student), false);
    }

    public function test_administrator_can_correct_an_enrollment(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create();
        $data = $this->validData(['enrolled_on' => now()->subDays(10)->toDateString()]);

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $data)
            ->assertRedirect(route('students.show', $enrollment->student))
            ->assertSessionHas('status', 'Matrícula actualizada correctamente.');

        $enrollment->refresh();
        $this->assertSame($data['academic_year_id'], $enrollment->academic_year_id);
        $this->assertSame($data['grade_id'], $enrollment->grade_id);
        $this->assertSame($data['career_id'], $enrollment->career_id);
        $this->assertSame($data['shift_id'], $enrollment->shift_id);
        $this->assertSame($data['section_id'], $enrollment->section_id);
        $this->assertSame($data['enrolled_on'], $enrollment->enrolled_on->toDateString());
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_correcting_can_clear_optional_fields(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create([
            'career_id' => Career::factory()->create()->id,
            'shift_id' => Shift::factory()->create()->id,
            'section_id' => Section::factory()->create()->id,
        ]);

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), [
            'academic_year_id' => $enrollment->academic_year_id,
            'grade_id' => $enrollment->grade_id,
            'career_id' => '',
            'shift_id' => '',
            'section_id' => '',
            'enrolled_on' => $enrollment->enrolled_on->toDateString(),
        ])->assertRedirect(route('students.show', $enrollment->student));

        $enrollment->refresh();
        $this->assertNull($enrollment->career_id);
        $this->assertNull($enrollment->shift_id);
        $this->assertNull($enrollment->section_id);
    }

    public function test_correcting_keeps_inactive_items_already_assigned_but_rejects_other_inactive_ones(): void
    {
        $admin = $this->administrator();
        $year = AcademicYear::factory()->inactive()->create();
        $grade = Grade::factory()->inactive()->create();
        $career = Career::factory()->inactive()->create();
        $enrollment = Enrollment::factory()->create([
            'academic_year_id' => $year->id,
            'grade_id' => $grade->id,
            'career_id' => $career->id,
        ]);

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), [
            'academic_year_id' => $year->id,
            'grade_id' => $grade->id,
            'career_id' => $career->id,
            'shift_id' => Shift::factory()->create()->id,
            'enrolled_on' => now()->subDay()->toDateString(),
        ])->assertRedirect(route('students.show', $enrollment->student));

        $enrollment->refresh();
        $this->assertSame($year->id, $enrollment->academic_year_id);
        $this->assertSame($grade->id, $enrollment->grade_id);
        $this->assertSame($career->id, $enrollment->career_id);
        $this->assertNotNull($enrollment->shift_id);

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), [
            'academic_year_id' => AcademicYear::factory()->inactive()->create()->id,
            'grade_id' => Grade::factory()->inactive()->create()->id,
            'career_id' => Career::factory()->inactive()->create()->id,
            'shift_id' => Shift::factory()->inactive()->create()->id,
            'section_id' => Section::factory()->inactive()->create()->id,
            'enrolled_on' => now()->toDateString(),
        ])->assertSessionHasErrors(['academic_year_id', 'grade_id', 'career_id', 'shift_id', 'section_id']);

        $this->assertSame($grade->id, $enrollment->fresh()->grade_id);
    }

    public function test_correcting_rejects_the_year_of_another_enrollment_of_the_same_student(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $first = Enrollment::factory()->for($student)->create();
        $second = Enrollment::factory()->for($student)->create();

        $this->actingAs($admin)->put(route('enrollments.update', $second), $this->validData(['academic_year_id' => $first->academic_year_id]))
            ->assertSessionHasErrors(['academic_year_id' => 'El estudiante ya tiene una matrícula en este año académico.']);
        $this->assertNotSame($first->academic_year_id, $second->fresh()->academic_year_id);

        $this->actingAs($admin)->put(route('enrollments.update', $second), $this->validData(['academic_year_id' => $second->academic_year_id]))
            ->assertRedirect(route('students.show', $student));
    }

    public function test_correcting_rejects_invalid_dates(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create();

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->validData(['enrolled_on' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors('enrolled_on');
        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->validData(['enrolled_on' => '']))
            ->assertSessionHasErrors('enrolled_on');
    }

    public function test_correcting_a_withdrawn_enrollment_cannot_move_enrolled_on_after_the_withdrawal(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->withdrawn()->create([
            'enrolled_on' => now()->subDays(30)->toDateString(),
            'withdrawn_on' => now()->subDays(10)->toDateString(),
        ]);
        $base = [
            'academic_year_id' => $enrollment->academic_year_id,
            'grade_id' => $enrollment->grade_id,
        ];

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $base + ['enrolled_on' => now()->subDays(9)->toDateString()])
            ->assertSessionHasErrors(['enrolled_on' => 'La fecha de matrícula no puede ser posterior a la fecha de retiro.']);
        $this->assertSame(now()->subDays(30)->toDateString(), $enrollment->fresh()->enrolled_on->toDateString());

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $base + ['enrolled_on' => now()->subDays(10)->toDateString()])
            ->assertRedirect(route('students.show', $enrollment->student));
    }

    public function test_simultaneous_duplicate_year_on_correction_returns_a_validation_error(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $enrollment = Enrollment::factory()->for($student)->create();
        $newYear = AcademicYear::factory()->create();
        $data = $this->validData(['academic_year_id' => $newYear->id]);

        Enrollment::updating(function () use ($student, $newYear, $data): void {
            DB::table('enrollments')->insert([
                'student_id' => $student->id,
                'academic_year_id' => $newYear->id,
                'grade_id' => $data['grade_id'],
                'enrolled_on' => now()->toDateString(),
                'status' => 'Matriculado',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $data)
                ->assertSessionHasErrors(['academic_year_id' => 'El estudiante ya tiene una matrícula en este año académico.']);
        } finally {
            Enrollment::flushEventListeners();
        }

        $this->assertNotSame($newYear->id, $enrollment->fresh()->academic_year_id);
    }

    public function test_history_is_ordered_by_year_descending_and_shows_every_field(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $old = Enrollment::factory()->for($student)->withdrawn()->create([
            'academic_year_id' => AcademicYear::factory()->create(['year' => 2024])->id,
            'grade_id' => Grade::factory()->create(['name' => 'Grado Antiguo'])->id,
            'enrolled_on' => '2024-02-05',
            'withdrawn_on' => '2024-06-20',
            'withdrawal_reason' => 'Cambio de ciudad',
        ]);
        $new = Enrollment::factory()->for($student)->create([
            'academic_year_id' => AcademicYear::factory()->create(['year' => 2027])->id,
            'grade_id' => Grade::factory()->create(['name' => 'Grado Nuevo'])->id,
            'career_id' => Career::factory()->create(['name' => 'Carrera Uno'])->id,
            'shift_id' => Shift::factory()->create(['name' => 'Jornada Uno'])->id,
            'section_id' => Section::factory()->create(['name' => 'Sección Uno'])->id,
            'enrolled_on' => '2027-02-01',
        ]);
        $middle = Enrollment::factory()->for($student)->create([
            'academic_year_id' => AcademicYear::factory()->create(['year' => 2025])->id,
            'enrolled_on' => '2025-02-03',
        ]);
        Enrollment::factory()->create();

        $this->actingAs($admin)->get(route('students.show', $student))->assertOk()
            ->assertSee('Matrículas')
            ->assertSeeInOrder(['2027', 'Grado Nuevo', 'Carrera Uno', 'Jornada Uno', 'Sección Uno', '01/02/2027', 'Vigente'])
            ->assertSeeInOrder(['2027', '2025', '2024'])
            ->assertSeeInOrder(['2024', 'Grado Antiguo', '05/02/2024', 'Retirada', '20/06/2024', 'Cambio de ciudad'])
            ->assertSee(route('enrollments.create', $student), false)
            ->assertSee(route('enrollments.edit', $new), false)
            ->assertSee(route('enrollments.withdraw.form', $new), false)
            ->assertSee(route('enrollments.reenter.form', $old), false)
            ->assertDontSee(route('enrollments.withdraw.form', $old), false)
            ->assertDontSee(route('enrollments.reenter.form', $middle), false);
    }

    public function test_history_shows_empty_message_and_escapes_output(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->get(route('students.show', $student))->assertOk()
            ->assertSee('Sin matrículas registradas.');

        Enrollment::factory()->for($student)->withdrawn()->create([
            'grade_id' => Grade::factory()->create(['name' => '<i>Grado</i>'])->id,
            'withdrawal_reason' => '<script>alert(1)</script>',
        ]);

        $this->actingAs($admin)->get(route('students.show', $student))->assertOk()
            ->assertSee('&lt;i&gt;Grado&lt;/i&gt;', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('Sin matrículas registradas.');
    }

    public function test_show_page_loads_the_history_without_n_plus_one_queries(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        Enrollment::factory()->count(5)->for($student)->create([
            'career_id' => Career::factory()->create()->id,
            'shift_id' => Shift::factory()->create()->id,
            'section_id' => Section::factory()->create()->id,
        ]);

        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('students.show', $student))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThan(20, $queries);
    }

    public function test_there_is_no_route_to_delete_an_enrollment(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create();

        $this->actingAs($admin)->delete("/enrollments/{$enrollment->id}")->assertStatus(405);
        $this->actingAs($admin)->delete("/enrollments/{$enrollment->id}/withdraw")->assertStatus(405);
        $this->actingAs($admin)->delete("/students/{$enrollment->student_id}/enrollments")->assertStatus(405);
        $this->assertSame(1, Enrollment::count());

        foreach (app('router')->getRoutes() as $route) {
            if (str_contains($route->uri(), 'enrollments')) {
                $this->assertNotContains('DELETE', $route->methods());
            }
        }
    }

    public function test_no_enrollment_action_deletes_the_record(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create();

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->validData());
        $this->actingAs($admin)->patch(route('enrollments.withdraw', $enrollment), ['withdrawn_on' => now()->toDateString()]);
        $this->actingAs($admin)->patch(route('enrollments.reenter', $enrollment));

        $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id]);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_a_student_with_enrollments_cannot_be_deleted(): void
    {
        $enrollment = Enrollment::factory()->create();

        $this->expectException(QueryException::class);

        try {
            $enrollment->student->delete();
        } finally {
            $this->assertDatabaseHas('students', ['id' => $enrollment->student_id]);
        }
    }

    public function test_catalog_items_used_by_enrollments_cannot_be_deleted(): void
    {
        $enrollment = Enrollment::factory()->create([
            'career_id' => Career::factory()->create()->id,
            'shift_id' => Shift::factory()->create()->id,
            'section_id' => Section::factory()->create()->id,
        ]);

        foreach (['academicYear', 'grade', 'career', 'shift', 'section'] as $relation) {
            try {
                $enrollment->{$relation}->delete();
                $this->fail("Se pudo borrar {$relation} con matrículas.");
            } catch (QueryException) {
                $this->assertDatabaseHas($enrollment->{$relation}->getTable(), ['id' => $enrollment->{$relation}->id]);
            }
        }
    }

    public function test_model_relations_and_status_cast(): void
    {
        $enrollment = Enrollment::factory()->create([
            'career_id' => Career::factory()->create()->id,
            'shift_id' => Shift::factory()->create()->id,
            'section_id' => Section::factory()->create()->id,
        ]);

        $this->assertTrue($enrollment->student->is(Student::find($enrollment->student_id)));
        $this->assertInstanceOf(AcademicYear::class, $enrollment->academicYear);
        $this->assertInstanceOf(Grade::class, $enrollment->grade);
        $this->assertInstanceOf(Career::class, $enrollment->career);
        $this->assertInstanceOf(Shift::class, $enrollment->shift);
        $this->assertInstanceOf(Section::class, $enrollment->section);
        $this->assertTrue($enrollment->student->enrollments->first()->is($enrollment));
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);
        $this->assertSame('Matriculado', $enrollment->getRawOriginal('status'));
        $this->assertSame('Retirado', EnrollmentStatus::Withdrawn->value);

        $withdrawn = Enrollment::factory()->withdrawn()->create();
        $this->assertSame(EnrollmentStatus::Withdrawn, $withdrawn->status);
        $this->assertNotNull($withdrawn->withdrawn_on);
    }

    public function test_database_rejects_two_enrollments_of_a_student_in_one_year(): void
    {
        $enrollment = Enrollment::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        Enrollment::factory()->create([
            'student_id' => $enrollment->student_id,
            'academic_year_id' => $enrollment->academic_year_id,
        ]);
    }

    public function test_enrolling_ignores_extra_fields_that_try_to_set_protected_columns(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();
        $other = Student::factory()->create();

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData([
            'student_id' => $other->id,
            'status' => 'Retirado',
            'withdrawn_on' => now()->toDateString(),
            'withdrawal_reason' => 'Inyectado',
        ]))->assertRedirect(route('students.show', $student));

        $this->assertSame(0, $other->enrollments()->count());
        $enrollment = $student->enrollments()->sole();
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);
        $this->assertNull($enrollment->withdrawn_on);
        $this->assertNull($enrollment->withdrawal_reason);
    }

    public function test_correcting_ignores_extra_fields_that_try_to_set_protected_columns(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create();
        $other = Student::factory()->create();

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->validData([
            'student_id' => $other->id,
            'status' => 'Retirado',
            'withdrawn_on' => now()->toDateString(),
            'withdrawal_reason' => 'Inyectado',
        ]))->assertRedirect(route('students.show', $enrollment->student_id));

        $enrollment->refresh();
        $this->assertNotSame($other->id, $enrollment->student_id);
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);
        $this->assertNull($enrollment->withdrawn_on);
        $this->assertNull($enrollment->withdrawal_reason);
        $this->assertSame(0, $other->enrollments()->count());
    }

    public function test_enrollment_date_boundary_uses_the_honduras_day_late_at_night(): void
    {
        $admin = $this->administrator();
        $this->travelTo(now('America/Tegucigalpa')->setTime(23, 30));

        $student = Student::factory()->create();
        $today = now('America/Tegucigalpa')->toDateString();
        $tomorrow = now('America/Tegucigalpa')->addDay()->toDateString();

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData(['enrolled_on' => $tomorrow]))
            ->assertSessionHasErrors(['enrolled_on' => 'La fecha de matrícula no puede ser futura.']);
        $this->assertSame(0, Enrollment::count());

        $this->actingAs($admin)->post(route('enrollments.store', $student), $this->validData(['enrolled_on' => $today]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('students.show', $student));
        $this->assertSame(1, Enrollment::count());

        $enrollment = Enrollment::factory()->create();
        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->validData(['enrolled_on' => $tomorrow]))
            ->assertSessionHasErrors('enrolled_on');
        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->validData(['enrolled_on' => $today]))
            ->assertSessionHasNoErrors();
    }

    public function test_withdrawal_date_boundary_uses_the_honduras_day_late_at_night(): void
    {
        $admin = $this->administrator();
        $this->travelTo(now('America/Tegucigalpa')->setTime(23, 30));

        $enrollment = Enrollment::factory()->create(['enrolled_on' => now()->subDays(20)->toDateString()]);
        $today = now('America/Tegucigalpa')->toDateString();
        $tomorrow = now('America/Tegucigalpa')->addDay()->toDateString();

        $this->actingAs($admin)->patch(route('enrollments.withdraw', $enrollment), ['withdrawn_on' => $tomorrow])
            ->assertSessionHasErrors(['withdrawn_on' => 'La fecha de retiro no puede ser futura.']);
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->fresh()->status);

        $this->actingAs($admin)->patch(route('enrollments.withdraw', $enrollment), ['withdrawn_on' => $today])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('students.show', $enrollment->student));
        $this->assertSame($today, $enrollment->fresh()->withdrawn_on->toDateString());
    }

    public function test_correction_rechecks_the_withdrawal_date_on_the_locked_row(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create(['enrolled_on' => now()->subDays(30)->toDateString()]);
        $id = $enrollment->id;
        $withdrawnOn = now()->subDays(20)->toDateString();
        $changed = false;

        // Otra petición retira la matrícula justo después de que esta la leyó,
        // así que la copia en memoria sigue "Matriculado".
        Enrollment::retrieved(function () use ($id, $withdrawnOn, &$changed): void {
            if (! $changed) {
                $changed = true;
                DB::table('enrollments')->where('id', $id)->update(['status' => 'Retirado', 'withdrawn_on' => $withdrawnOn]);
            }
        });

        try {
            $this->actingAs($admin)->put(route('enrollments.update', $enrollment), [
                'academic_year_id' => $enrollment->academic_year_id,
                'grade_id' => $enrollment->grade_id,
                'enrolled_on' => now()->subDays(10)->toDateString(),
            ])->assertSessionHasErrors(['enrolled_on' => 'La fecha de matrícula no puede ser posterior a la fecha de retiro.']);
        } finally {
            Enrollment::flushEventListeners();
        }

        $this->assertTrue($changed);
        $this->assertSame(now()->subDays(30)->toDateString(), $enrollment->fresh()->enrolled_on->toDateString());
    }

    public function test_model_status_helpers_and_default_status(): void
    {
        $this->assertSame(EnrollmentStatus::Enrolled, (new Enrollment)->status);
        $this->assertTrue(Enrollment::factory()->make()->isEnrolled());
        $this->assertFalse(Enrollment::factory()->make()->isWithdrawn());
        $this->assertTrue(Enrollment::factory()->withdrawn()->make()->isWithdrawn());
        $this->assertFalse(Enrollment::factory()->withdrawn()->make()->isEnrolled());
    }

    public function test_empty_history_row_spans_every_visible_column(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->get(route('students.show', $student))->assertOk()
            ->assertSee('<td colspan="9">Sin matrículas registradas.</td>', false);

        $viewer = $this->userWith(['students.view', 'enrollments.view']);
        $this->actingAs($viewer)->get(route('students.show', $student))->assertOk()
            ->assertSee('<td colspan="8">Sin matrículas registradas.</td>', false);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function inconsistentRows(): array
    {
        return [
            'estado desconocido' => [['status' => 'Otro', 'withdrawn_on' => null]],
            'retirado sin fecha de retiro' => [['status' => 'Retirado', 'withdrawn_on' => null]],
            'matriculado con fecha de retiro' => [['status' => 'Matriculado', 'withdrawn_on' => '2026-04-01']],
            'retiro anterior a la matrícula' => [['status' => 'Retirado', 'withdrawn_on' => '2026-03-09']],
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    #[DataProvider('inconsistentRows')]
    public function test_database_rejects_inconsistent_enrollment_rows(array $state): void
    {
        $this->expectException(QueryException::class);

        DB::table('enrollments')->insert($state + $this->rawRow());
    }

    public function test_database_accepts_consistent_enrollment_rows(): void
    {
        $this->assertTrue(DB::table('enrollments')->insert(['status' => 'Matriculado', 'withdrawn_on' => null] + $this->rawRow()));
        $this->assertTrue(DB::table('enrollments')->insert(['status' => 'Retirado', 'withdrawn_on' => '2026-03-10'] + $this->rawRow()));
    }

    /**
     * @return array<string, mixed>
     */
    private function rawRow(): array
    {
        return [
            'student_id' => Student::factory()->create()->id,
            'academic_year_id' => AcademicYear::factory()->create()->id,
            'grade_id' => Grade::factory()->create()->id,
            'enrolled_on' => '2026-03-10',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    // --- Matrículas con resultado o propuestas de transición --------------------------

    private const LOCKED_MESSAGE = 'No se puede cambiar el año o el grado de una matrícula con resultado académico o con propuestas de transición.';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sameFields(Enrollment $enrollment, array $overrides = []): array
    {
        return array_merge([
            'academic_year_id' => $enrollment->academic_year_id,
            'grade_id' => $enrollment->grade_id,
            'career_id' => $enrollment->career_id,
            'shift_id' => $enrollment->shift_id,
            'section_id' => $enrollment->section_id,
            'enrolled_on' => $enrollment->enrolled_on->toDateString(),
        ], $overrides);
    }

    public function test_year_and_grade_cannot_change_when_the_enrollment_has_an_academic_result(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create();
        DB::table('enrollments')->where('id', $enrollment->id)->update(['academic_result' => 'Aprobado', 'result_recorded_at' => now(), 'result_recorded_by' => $admin->id]);
        $enrollment = $enrollment->fresh();

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameFields($enrollment, ['grade_id' => Grade::factory()->create()->id]))
            ->assertSessionHasErrors(['grade_id' => self::LOCKED_MESSAGE]);
        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameFields($enrollment, ['academic_year_id' => AcademicYear::factory()->create()->id]))
            ->assertSessionHasErrors(['academic_year_id' => self::LOCKED_MESSAGE]);

        $this->assertSame($enrollment->grade_id, $enrollment->fresh()->grade_id);
        $this->assertSame($enrollment->academic_year_id, $enrollment->fresh()->academic_year_id);

        $shift = Shift::factory()->create();
        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameFields($enrollment, ['shift_id' => $shift->id]))->assertSessionHasNoErrors();
        $this->assertSame($shift->id, $enrollment->fresh()->shift_id);
    }

    public function test_year_and_grade_cannot_change_when_the_enrollment_is_the_source_of_a_proposal(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create();
        EnrollmentProposal::factory()->create(['source_enrollment_id' => $enrollment->id]);

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameFields($enrollment, ['grade_id' => Grade::factory()->create()->id]))
            ->assertSessionHasErrors(['grade_id' => self::LOCKED_MESSAGE]);
        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameFields($enrollment, ['academic_year_id' => AcademicYear::factory()->create()->id]))
            ->assertSessionHasErrors(['academic_year_id' => self::LOCKED_MESSAGE]);
        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameFields($enrollment, ['enrolled_on' => '2026-01-20']))->assertSessionHasNoErrors();
    }

    public function test_year_and_grade_cannot_change_when_the_enrollment_was_created_by_a_proposal(): void
    {
        $admin = $this->administrator();
        $created = Enrollment::factory()->create();
        $proposal = EnrollmentProposal::factory()->confirmed()->create();
        $proposal->forceFill(['created_enrollment_id' => $created->id])->save();

        $this->actingAs($admin)->put(route('enrollments.update', $created), $this->sameFields($created, ['grade_id' => Grade::factory()->create()->id]))
            ->assertSessionHasErrors(['grade_id' => self::LOCKED_MESSAGE]);
        $this->actingAs($admin)->put(route('enrollments.update', $created), $this->sameFields($created, ['academic_year_id' => AcademicYear::factory()->create()->id]))
            ->assertSessionHasErrors(['academic_year_id' => self::LOCKED_MESSAGE]);
        $this->actingAs($admin)->put(route('enrollments.update', $created), $this->sameFields($created, ['section_id' => null]))->assertSessionHasNoErrors();
    }
}
