<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentRegistrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    private function viewerOnly(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->givePermissionTo('students.view');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validData(array $overrides = []): array
    {
        return array_merge([
            'first_names' => 'Marta Elena',
            'last_names' => 'Cruz Rivera',
            'dni' => '0601-1990-01234',
            'birth_date' => '2005-03-14',
            'phone' => '9999-0000',
            'address' => 'Barrio El Centro, Choluteca',
        ], $overrides);
    }

    public function test_guest_is_redirected_to_login_on_every_new_route(): void
    {
        $student = Student::factory()->create();

        $this->get('/students/create')->assertRedirect('/login');
        $this->post('/students', $this->validData())->assertRedirect('/login');
        $this->get('/students/'.$student->id)->assertRedirect('/login');
        $this->get('/students/'.$student->id.'/edit')->assertRedirect('/login');
        $this->put('/students/'.$student->id, $this->validData())->assertRedirect('/login');
        $this->assertDatabaseCount('students', 1);
    }

    public function test_cashier_and_director_get_403_on_every_new_route(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $student = Student::factory()->create();

        foreach ([User::factory()->create(), User::factory()->create()->givePermissionTo('dashboard.view')] as $user) {

            $this->actingAs($user)->get('/students/create')->assertForbidden();
            $this->actingAs($user)->post('/students', $this->validData())->assertForbidden();
            $this->actingAs($user)->get('/students/'.$student->id)->assertForbidden();
            $this->actingAs($user)->get('/students/'.$student->id.'/edit')->assertForbidden();
            $this->actingAs($user)->put('/students/'.$student->id, $this->validData())->assertForbidden();
        }

        $this->assertDatabaseCount('students', 1);
    }

    public function test_user_with_only_view_permission_can_see_the_record_but_not_create_or_edit(): void
    {
        $viewer = $this->viewerOnly();
        $student = Student::factory()->create(['first_names' => 'Visible']);

        $this->actingAs($viewer)->get('/students/'.$student->id)->assertOk()->assertSee('Visible');
        $this->actingAs($viewer)->get('/students/create')->assertForbidden();
        $this->actingAs($viewer)->post('/students', $this->validData())->assertForbidden();
        $this->actingAs($viewer)->get('/students/'.$student->id.'/edit')->assertForbidden();
        $this->actingAs($viewer)->put('/students/'.$student->id, $this->validData())->assertForbidden();
        $this->assertDatabaseCount('students', 1);
    }

    public function test_administrator_sees_the_create_form(): void
    {
        $this->actingAs($this->administrator())->get('/students/create')->assertOk()
            ->assertSee('Registrar estudiante | Tesorería IHER')
            ->assertSee('name="_token"', false)
            ->assertSee('for="first_names"', false)
            ->assertSee('Cancelar');
    }

    public function test_administrator_registers_a_complete_student(): void
    {
        $admin = $this->administrator();

        $response = $this->actingAs($admin)->post('/students', $this->validData());

        $student = Student::firstOrFail();
        $response->assertRedirect(route('students.show', $student))
            ->assertSessionHas('status', 'Estudiante registrado correctamente.');
        $this->assertSame('0601199001234', $student->dni);
        $this->assertSame('Marta Elena', $student->first_names);
        $this->assertSame('Cruz Rivera', $student->last_names);
        $this->assertSame('2005-03-14', $student->birth_date->toDateString());
        $this->assertSame('9999-0000', $student->phone);
        $this->assertSame('Barrio El Centro, Choluteca', $student->address);
    }

    public function test_administrator_registers_a_student_with_only_names(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/students', [
            'first_names' => 'Luis',
            'last_names' => 'Mejia',
            'dni' => '',
            'birth_date' => '',
            'phone' => '',
            'address' => '',
        ])->assertSessionHasNoErrors();

        $student = Student::firstOrFail();
        $this->assertNull($student->dni);
        $this->assertNull($student->birth_date);
        $this->assertNull($student->phone);
        $this->assertNull($student->address);
    }

    public function test_several_students_without_dni_can_be_registered(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/students', ['first_names' => 'Ana', 'last_names' => 'Uno'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/students', ['first_names' => 'Eva', 'last_names' => 'Dos'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('students', 2);
    }

    public function test_dni_with_hyphens_is_stored_with_digits_only(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/students', $this->validData(['dni' => '0801-2000-05678']));

        $this->assertDatabaseHas('students', ['dni' => '0801200005678']);
    }

    public function test_dni_with_wrong_length_is_rejected(): void
    {
        $admin = $this->administrator();

        foreach (['0601-1990-0123', '0601-1990-012345', '1234'] as $dni) {
            $this->actingAs($admin)->post('/students', $this->validData(['dni' => $dni]))->assertSessionHasErrors('dni');
        }

        $this->assertDatabaseCount('students', 0);
    }

    public function test_duplicate_dni_is_rejected_with_and_without_hyphens_and_cannot_be_confirmed(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['dni' => '0601199001234']);

        foreach (['0601199001234', '0601-1990-01234'] as $dni) {
            $this->actingAs($admin)->post('/students', $this->validData(['dni' => $dni, 'first_names' => 'Otra']))
                ->assertSessionHasErrors(['dni' => 'Ya existe un estudiante registrado con este DNI.']);
            $this->actingAs($admin)->post('/students', $this->validData(['dni' => $dni, 'first_names' => 'Otra', 'confirm_duplicate' => '1']))
                ->assertSessionHasErrors(['dni' => 'Ya existe un estudiante registrado con este DNI.']);
        }

        $this->assertDatabaseCount('students', 1);
    }

    public function test_names_are_required(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/students', ['first_names' => '', 'last_names' => ''])
            ->assertSessionHasErrors([
                'first_names' => 'Los nombres son obligatorios.',
                'last_names' => 'Los apellidos son obligatorios.',
            ]);
        $this->actingAs($admin)->post('/students', ['first_names' => '   ', 'last_names' => '   '])
            ->assertSessionHasErrors(['first_names', 'last_names']);

        $this->assertDatabaseCount('students', 0);
    }

    public function test_future_birth_date_is_rejected_but_today_is_accepted(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/students', $this->validData(['dni' => '', 'birth_date' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors(['birth_date' => 'La fecha de nacimiento no puede ser futura.']);
        $this->actingAs($admin)->post('/students', $this->validData(['dni' => '', 'birth_date' => 'no-es-fecha']))
            ->assertSessionHasErrors('birth_date');
        $this->assertDatabaseCount('students', 0);

        $this->actingAs($admin)->post('/students', $this->validData(['dni' => '', 'birth_date' => now()->toDateString()]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('students', 1);
    }

    public function test_maximum_lengths_are_enforced(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/students', $this->validData([
            'dni' => '',
            'first_names' => str_repeat('a', 101),
            'last_names' => str_repeat('b', 101),
            'phone' => str_repeat('1', 21),
            'address' => str_repeat('c', 256),
        ]))->assertSessionHasErrors(['first_names', 'last_names', 'phone', 'address']);

        $this->actingAs($admin)->post('/students', $this->validData([
            'dni' => '',
            'first_names' => str_repeat('a', 100),
            'last_names' => str_repeat('b', 100),
            'phone' => str_repeat('1', 20),
            'address' => str_repeat('c', 255),
        ]))->assertSessionHasNoErrors();
    }

    public function test_non_text_values_are_rejected(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/students', $this->validData(['dni' => '', 'first_names' => ['a'], 'phone' => ['1'], 'address' => ['x']]))
            ->assertSessionHasErrors(['first_names', 'phone', 'address']);
        $this->actingAs($admin)->post('/students', $this->validData(['dni' => ['0601199001234']]))
            ->assertSessionHasErrors('dni');
    }

    public function test_names_are_trimmed_and_inner_spaces_collapsed(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->post('/students', $this->validData([
            'dni' => '',
            'first_names' => "  Marta   Elena \t",
            'last_names' => '  Cruz    Rivera  ',
        ]))->assertSessionHasNoErrors();

        $student = Student::firstOrFail();
        $this->assertSame('Marta Elena', $student->first_names);
        $this->assertSame('Cruz Rivera', $student->last_names);
    }

    public function test_possible_duplicate_requires_confirmation(): void
    {
        $admin = $this->administrator();
        Student::factory()->withoutDni()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->post('/students', $this->validData(['dni' => '', 'first_names' => 'marta  elena']))
            ->assertSessionHasErrors(['confirm_duplicate' => 'Ya existe un estudiante con los mismos nombres, apellidos y fecha de nacimiento. Confirme que se trata de otra persona para continuar.']);

        $this->assertDatabaseCount('students', 1);
    }

    public function test_create_form_shows_the_confirmation_checkbox_only_after_a_possible_duplicate(): void
    {
        $admin = $this->administrator();
        Student::factory()->withoutDni()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->get('/students/create')->assertDontSee('confirm_duplicate', false);

        $this->actingAs($admin)->from('/students/create')->followingRedirects()
            ->post('/students', $this->validData(['dni' => '']))
            ->assertSee('name="confirm_duplicate"', false)
            ->assertSee('Confirmo que es otra persona');
    }

    public function test_possible_duplicate_is_saved_when_confirmed(): void
    {
        $admin = $this->administrator();
        Student::factory()->withoutDni()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->post('/students', $this->validData(['dni' => '', 'confirm_duplicate' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('students', 2);
    }

    public function test_two_students_without_birth_date_and_same_names_are_a_possible_duplicate(): void
    {
        $admin = $this->administrator();
        Student::factory()->withoutDni()->create(['first_names' => 'Luis', 'last_names' => 'Mejia', 'birth_date' => null]);

        $this->actingAs($admin)->post('/students', ['first_names' => 'Luis', 'last_names' => 'Mejia'])
            ->assertSessionHasErrors('confirm_duplicate');
        $this->assertDatabaseCount('students', 1);

        $this->actingAs($admin)->post('/students', ['first_names' => 'Luis', 'last_names' => 'Mejia', 'confirm_duplicate' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('students', 2);
    }

    public function test_same_names_with_different_birth_date_are_not_a_possible_duplicate(): void
    {
        $admin = $this->administrator();
        Student::factory()->create(['first_names' => 'Luis', 'last_names' => 'Mejia', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->post('/students', ['first_names' => 'Luis', 'last_names' => 'Mejia'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/students', ['first_names' => 'Luis', 'last_names' => 'Mejia', 'birth_date' => '2006-01-01'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('students', 3);
    }

    public function test_show_displays_all_the_data_with_formatted_dni(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create([
            'dni' => '0601199001234',
            'first_names' => 'Marta Elena',
            'last_names' => 'Cruz Rivera',
            'birth_date' => '2005-03-14',
            'phone' => '9999-0000',
            'address' => '<i>Barrio</i> Centro',
        ]);

        $this->actingAs($admin)->get('/students/'.$student->id)->assertOk()
            ->assertSee('Marta Elena')
            ->assertSee('Cruz Rivera')
            ->assertSee('0601-1990-01234')
            ->assertSee('14/03/2005')
            ->assertSee('9999-0000')
            ->assertSee('&lt;i&gt;Barrio&lt;/i&gt; Centro', false)
            ->assertSee('Volver a estudiantes')
            ->assertSee(route('students.edit', $student), false);
    }

    public function test_show_displays_placeholders_for_missing_data(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->withoutDni()->create(['birth_date' => null, 'phone' => null, 'address' => null]);

        $this->actingAs($admin)->get('/students/'.$student->id)->assertOk()
            ->assertSee('Sin DNI')
            ->assertSee('No registrado');
    }

    public function test_show_displays_the_status_message_and_hides_edit_without_permission(): void
    {
        $viewer = $this->viewerOnly();
        $student = Student::factory()->create();

        $this->actingAs($viewer)->withSession(['status' => 'Estudiante registrado correctamente.'])
            ->get('/students/'.$student->id)
            ->assertSee('Estudiante registrado correctamente.')
            ->assertDontSee(route('students.edit', $student), false);
    }

    public function test_show_of_a_missing_student_is_404(): void
    {
        $this->actingAs($this->administrator())->get('/students/9999')->assertNotFound();
    }

    public function test_edit_form_is_prefilled_with_formatted_dni(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['dni' => '0601199001234', 'first_names' => 'Marta Elena', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->get('/students/'.$student->id.'/edit')->assertOk()
            ->assertSee('Editar estudiante | Tesorería IHER')
            ->assertSee('name="_method" value="PUT"', false)
            ->assertSee('value="0601-1990-01234"', false)
            ->assertSee('value="Marta Elena"', false)
            ->assertSee('value="2005-03-14"', false)
            ->assertSee('Cancelar');
    }

    public function test_administrator_updates_a_student(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['dni' => '0601199001234']);

        $this->actingAs($admin)->put('/students/'.$student->id, $this->validData([
            'first_names' => '  Nueva   Persona ',
            'last_names' => 'Otro Apellido',
            'dni' => '0801-2000-05678',
            'phone' => '',
            'address' => '',
        ]))->assertRedirect(route('students.show', $student))
            ->assertSessionHas('status', 'Estudiante actualizado correctamente.');

        $student->refresh();
        $this->assertSame('Nueva Persona', $student->first_names);
        $this->assertSame('Otro Apellido', $student->last_names);
        $this->assertSame('0801200005678', $student->dni);
        $this->assertNull($student->phone);
        $this->assertDatabaseCount('students', 1);
    }

    public function test_update_validates_the_data(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->put('/students/'.$student->id, ['first_names' => '', 'last_names' => '', 'dni' => '123', 'birth_date' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors(['first_names', 'last_names', 'dni', 'birth_date']);
    }

    public function test_own_dni_is_not_a_duplicate_but_another_students_dni_is(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['dni' => '0601199001234']);
        Student::factory()->create(['dni' => '0801200005678']);

        $this->actingAs($admin)->put('/students/'.$student->id, $this->validData(['dni' => '0601-1990-01234', 'first_names' => 'Cambiado']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Cambiado', $student->refresh()->first_names);

        $this->actingAs($admin)->put('/students/'.$student->id, $this->validData(['dni' => '0801-2000-05678', 'confirm_duplicate' => '1']))
            ->assertSessionHasErrors(['dni' => 'Ya existe un estudiante registrado con este DNI.']);
        $this->assertSame('0601199001234', $student->refresh()->dni);
    }

    public function test_own_record_is_not_a_possible_duplicate_when_editing(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->withoutDni()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->put('/students/'.$student->id, $this->validData(['dni' => '', 'phone' => '1111-2222']))
            ->assertSessionHasNoErrors();
        $this->assertSame('1111-2222', $student->refresh()->phone);
    }

    public function test_editing_into_a_possible_duplicate_requires_confirmation(): void
    {
        $admin = $this->administrator();
        Student::factory()->withoutDni()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera', 'birth_date' => '2005-03-14']);
        $student = Student::factory()->withoutDni()->create(['first_names' => 'Otra', 'last_names' => 'Persona', 'birth_date' => '2005-03-14']);
        $data = $this->validData(['dni' => '']);

        $this->actingAs($admin)->put('/students/'.$student->id, $data)->assertSessionHasErrors('confirm_duplicate');
        $this->assertSame('Otra', $student->refresh()->first_names);

        $this->actingAs($admin)->put('/students/'.$student->id, $data + ['confirm_duplicate' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('Marta Elena', $student->refresh()->first_names);
    }

    private function insertCompetingStudentWithDni(string $dni): void
    {
        DB::table('students')->insert([
            'dni' => $dni,
            'first_names' => 'Carrera',
            'last_names' => 'Concurrente',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_dni_race_on_store_returns_a_validation_error_instead_of_a_server_error(): void
    {
        $admin = $this->administrator();
        Student::creating(fn (Student $student) => $this->insertCompetingStudentWithDni($student->dni));

        try {
            $this->actingAs($admin)->from('/students/create')->post('/students', $this->validData())
                ->assertRedirect('/students/create')
                ->assertSessionHasErrors(['dni' => 'Ya existe un estudiante registrado con este DNI.'])
                ->assertSessionHasInput('first_names', 'Marta Elena');
        } finally {
            Student::flushEventListeners();
        }

        $this->assertSame(1, Student::where('dni', '0601199001234')->count());
    }

    public function test_dni_race_on_update_returns_a_validation_error_instead_of_a_server_error(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['dni' => '0801200005678']);
        Student::updating(function (Student $student): void {
            if ($student->dni === '0601199001234') {
                $this->insertCompetingStudentWithDni($student->dni);
            }
        });

        try {
            $this->actingAs($admin)->from('/students/'.$student->id.'/edit')
                ->put('/students/'.$student->id, $this->validData(['first_names' => 'Marta Elena']))
                ->assertRedirect('/students/'.$student->id.'/edit')
                ->assertSessionHasErrors(['dni' => 'Ya existe un estudiante registrado con este DNI.']);
        } finally {
            Student::flushEventListeners();
        }

        $this->assertSame(1, Student::where('dni', '0601199001234')->count());
        $this->assertSame('0801200005678', $student->refresh()->dni);
    }

    public function test_editing_only_the_phone_of_a_confirmed_duplicate_does_not_ask_again(): void
    {
        $admin = $this->administrator();
        $attributes = ['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera', 'birth_date' => '2005-03-14'];
        $first = Student::factory()->withoutDni()->create($attributes);
        Student::factory()->withoutDni()->create($attributes);
        $third = Student::factory()->withoutDni()->create(['first_names' => 'Otra', 'last_names' => 'Persona', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->put('/students/'.$first->id, $this->validData(['dni' => '', 'phone' => '1111-2222']))
            ->assertSessionHasNoErrors();
        $this->assertSame('1111-2222', $first->refresh()->phone);

        $this->actingAs($admin)->put('/students/'.$third->id, $this->validData(['dni' => '']))
            ->assertSessionHasErrors('confirm_duplicate');
        $this->assertSame('Otra', $third->refresh()->first_names);
    }

    public function test_editing_a_student_without_birth_date_only_asks_when_the_identity_changes(): void
    {
        $admin = $this->administrator();
        $attributes = ['first_names' => 'Luis', 'last_names' => 'Mejia', 'birth_date' => null];
        $first = Student::factory()->withoutDni()->create($attributes);
        Student::factory()->withoutDni()->create($attributes);

        $this->actingAs($admin)->put('/students/'.$first->id, ['first_names' => 'Luis', 'last_names' => 'Mejia', 'phone' => '1111-2222'])
            ->assertSessionHasNoErrors();
        $this->assertSame('1111-2222', $first->refresh()->phone);
    }

    public function test_confirmation_checkbox_stays_checked_when_another_error_occurs(): void
    {
        $admin = $this->administrator();
        Student::factory()->withoutDni()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->from('/students/create')->followingRedirects()
            ->post('/students', $this->validData(['dni' => '', 'confirm_duplicate' => '1', 'phone' => str_repeat('1', 21)]))
            ->assertSee('name="confirm_duplicate"', false)
            ->assertSeeInOrder(['name="confirm_duplicate"', 'checked'], false);
    }

    public function test_edit_form_keeps_the_confirmation_checkbox_checked_when_another_error_occurs(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->withoutDni()->create(['first_names' => 'Otra', 'last_names' => 'Persona', 'birth_date' => '2005-03-14']);
        Student::factory()->withoutDni()->create(['first_names' => 'Marta Elena', 'last_names' => 'Cruz Rivera', 'birth_date' => '2005-03-14']);

        $this->actingAs($admin)->from('/students/'.$student->id.'/edit')->followingRedirects()
            ->put('/students/'.$student->id, $this->validData(['dni' => '', 'confirm_duplicate' => '1', 'phone' => str_repeat('1', 21)]))
            ->assertSee('name="confirm_duplicate"', false)
            ->assertSeeInOrder(['name="confirm_duplicate"', 'checked'], false);
    }

    public function test_dni_with_letters_or_other_characters_is_rejected_instead_of_cleaned(): void
    {
        $admin = $this->administrator();

        foreach (['0601-1990-01234x', 'DNI 0601199001234'] as $dni) {
            $this->actingAs($admin)->post('/students', $this->validData(['dni' => $dni]))
                ->assertSessionHasErrors(['dni' => 'El DNI solo puede contener números y guiones.']);
        }
        $this->assertDatabaseCount('students', 0);

        foreach (['0601 1990 01234', '0601-1990-01234'] as $index => $dni) {
            $this->actingAs($admin)->post('/students', $this->validData(['dni' => $dni, 'first_names' => 'Persona '.$index]))
                ->assertSessionHasNoErrors();
            Student::query()->delete();
        }

        $this->actingAs($admin)->post('/students', $this->validData(['dni' => '   ']))->assertSessionHasNoErrors();
        $this->assertNull(Student::firstOrFail()->dni);
    }

    public function test_validation_error_keeps_what_was_typed(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->from('/students/create')->post('/students', $this->validData(['phone' => str_repeat('1', 21)]))
            ->assertRedirect('/students/create')
            ->assertSessionHasErrors('phone')
            ->assertSessionHasInput('first_names', 'Marta Elena')
            ->assertSessionHasInput('last_names', 'Cruz Rivera')
            ->assertSessionHasInput('phone', str_repeat('1', 21));
    }

    public function test_inactive_account_cannot_register_or_update_students(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create(['first_names' => 'Original']);
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->post('/students', $this->validData())->assertRedirect('/login');
        $this->assertGuest();

        $this->actingAs($admin)->put('/students/'.$student->id, $this->validData())->assertRedirect('/login');
        $this->assertGuest();

        $this->assertDatabaseCount('students', 1);
        $this->assertSame('Original', $student->refresh()->first_names);
    }

    public function test_there_is_no_delete_route_for_students(): void
    {
        $admin = $this->administrator();
        $student = Student::factory()->create();

        $this->actingAs($admin)->delete('/students/'.$student->id)->assertStatus(405);
        $this->assertDatabaseCount('students', 1);
    }

    public function test_list_links_depend_on_permissions(): void
    {
        $admin = $this->administrator();
        $viewer = User::factory()->create()->givePermissionTo('students.view');
        $student = Student::factory()->create();

        $this->actingAs($admin)->get('/students')->assertOk()
            ->assertSee(route('students.create'), false)
            ->assertSee(route('students.show', $student), false)
            ->assertSee(route('students.edit', $student), false);

        $this->actingAs($viewer)->get('/students')->assertOk()
            ->assertDontSee(route('students.create'), false)
            ->assertSee(route('students.show', $student), false)
            ->assertDontSee(route('students.edit', $student), false);
    }
}
