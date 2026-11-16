<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class EnrollmentWithdrawalTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    private function activeEnrollment(): Enrollment
    {
        return Enrollment::factory()->create(['enrolled_on' => now()->subDays(20)->toDateString()]);
    }

    public function test_withdraw_form_shows_the_student_and_cancel_link(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->activeEnrollment();

        $this->actingAs($admin)->get(route('enrollments.withdraw.form', $enrollment))->assertOk()
            ->assertSee('Retirar matrícula | Tesorería IHER')
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee($enrollment->student->first_names)
            ->assertSee($enrollment->student->formatted_dni)
            ->assertSee('name="withdrawn_on"', false)
            ->assertSee('name="withdrawal_reason"', false)
            ->assertSee(route('students.show', $enrollment->student), false);
    }

    public function test_administrator_can_withdraw_with_date_and_reason(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->activeEnrollment();
        $date = now()->subDays(5)->toDateString();

        $this->actingAs($admin)->patch(route('enrollments.withdraw', $enrollment), [
            'withdrawn_on' => $date,
            'withdrawal_reason' => '  Cambio de ciudad  ',
        ])->assertRedirect(route('students.show', $enrollment->student))
            ->assertSessionHas('status', 'Retiro registrado correctamente.');

        $enrollment->refresh();
        $this->assertSame(EnrollmentStatus::Withdrawn, $enrollment->status);
        $this->assertSame($date, $enrollment->withdrawn_on->toDateString());
        $this->assertSame('Cambio de ciudad', $enrollment->withdrawal_reason);
    }

    public function test_reason_is_optional_and_a_blank_reason_is_stored_as_null(): void
    {
        $admin = $this->administrator();
        $first = $this->activeEnrollment();
        $second = $this->activeEnrollment();

        $this->actingAs($admin)->patch(route('enrollments.withdraw', $first), ['withdrawn_on' => now()->toDateString()])
            ->assertRedirect(route('students.show', $first->student));
        $this->actingAs($admin)->patch(route('enrollments.withdraw', $second), ['withdrawn_on' => now()->toDateString(), 'withdrawal_reason' => '   '])
            ->assertRedirect(route('students.show', $second->student));

        $this->assertNull($first->fresh()->withdrawal_reason);
        $this->assertNull($second->fresh()->withdrawal_reason);
        $this->assertSame(EnrollmentStatus::Withdrawn, $first->fresh()->status);
    }

    public function test_withdrawal_date_is_required_valid_not_future_and_not_before_enrollment(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->activeEnrollment();
        $url = route('enrollments.withdraw', $enrollment);

        $this->actingAs($admin)->patch($url, [])
            ->assertSessionHasErrors(['withdrawn_on' => 'Ingrese la fecha de retiro.']);
        $this->actingAs($admin)->patch($url, ['withdrawn_on' => 'ayer'])
            ->assertSessionHasErrors(['withdrawn_on' => 'Ingrese una fecha de retiro válida.']);
        $this->actingAs($admin)->patch($url, ['withdrawn_on' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors(['withdrawn_on' => 'La fecha de retiro no puede ser futura.']);
        $this->actingAs($admin)->patch($url, ['withdrawn_on' => now()->subDays(21)->toDateString()])
            ->assertSessionHasErrors(['withdrawn_on' => 'La fecha de retiro no puede ser anterior a la fecha de matrícula.']);

        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->fresh()->status);
        $this->assertNull($enrollment->fresh()->withdrawn_on);

        $this->actingAs($admin)->patch($url, ['withdrawn_on' => now()->subDays(20)->toDateString()])
            ->assertRedirect(route('students.show', $enrollment->student));
    }

    public function test_reason_has_a_maximum_of_255_characters(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->activeEnrollment();
        $url = route('enrollments.withdraw', $enrollment);

        $this->actingAs($admin)->patch($url, ['withdrawn_on' => now()->toDateString(), 'withdrawal_reason' => str_repeat('a', 256)])
            ->assertSessionHasErrors(['withdrawal_reason' => 'El motivo no puede superar los 255 caracteres.']);
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->fresh()->status);

        $this->actingAs($admin)->patch($url, ['withdrawn_on' => now()->toDateString(), 'withdrawal_reason' => str_repeat('a', 255)])
            ->assertRedirect(route('students.show', $enrollment->student));
        $this->assertSame(255, strlen($enrollment->fresh()->withdrawal_reason));

        $other = $this->activeEnrollment();
        $this->actingAs($admin)->patch(route('enrollments.withdraw', $other), ['withdrawn_on' => now()->toDateString(), 'withdrawal_reason' => ['a']])
            ->assertSessionHasErrors('withdrawal_reason');
    }

    public function test_input_is_kept_after_a_withdrawal_error(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->activeEnrollment();
        $form = route('enrollments.withdraw.form', $enrollment);

        $this->actingAs($admin)->from($form)->followingRedirects()->patch(route('enrollments.withdraw', $enrollment), [
            'withdrawn_on' => now()->addDays(3)->toDateString(),
            'withdrawal_reason' => 'Motivo escrito',
        ])->assertOk()
            ->assertSee('value="'.now()->addDays(3)->toDateString().'"', false)
            ->assertSee('Motivo escrito')
            ->assertSee('La fecha de retiro no puede ser futura.');
    }

    public function test_withdrawing_twice_is_rejected_without_changes(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->withdrawn()->create([
            'enrolled_on' => now()->subDays(30)->toDateString(),
            'withdrawn_on' => now()->subDays(10)->toDateString(),
            'withdrawal_reason' => 'Motivo original',
        ]);

        $this->actingAs($admin)->patch(route('enrollments.withdraw', $enrollment), [
            'withdrawn_on' => now()->subDays(2)->toDateString(),
            'withdrawal_reason' => 'Otro motivo',
        ])->assertRedirect(route('students.show', $enrollment->student))
            ->assertSessionHasErrors(['enrollment' => 'La matrícula ya está retirada.']);

        $enrollment->refresh();
        $this->assertSame(now()->subDays(10)->toDateString(), $enrollment->withdrawn_on->toDateString());
        $this->assertSame('Motivo original', $enrollment->withdrawal_reason);
    }

    public function test_reenter_clears_the_withdrawal_date_and_reason(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->withdrawn()->create();

        $this->actingAs($admin)->patch(route('enrollments.reenter', $enrollment))
            ->assertRedirect(route('students.show', $enrollment->student))
            ->assertSessionHas('status', 'Reingreso registrado correctamente.');

        $enrollment->refresh();
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);
        $this->assertNull($enrollment->withdrawn_on);
        $this->assertNull($enrollment->withdrawal_reason);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_reentering_an_active_enrollment_is_rejected_without_changes(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->activeEnrollment();

        $this->actingAs($admin)->patch(route('enrollments.reenter', $enrollment))
            ->assertSessionHasErrors(['enrollment' => 'La matrícula no está retirada.']);

        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->fresh()->status);
    }

    public function test_an_enrollment_can_be_withdrawn_again_after_reentering(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->withdrawn()->create();

        $this->actingAs($admin)->patch(route('enrollments.reenter', $enrollment));
        $this->actingAs($admin)->patch(route('enrollments.withdraw', $enrollment), ['withdrawn_on' => now()->toDateString(), 'withdrawal_reason' => 'Otra vez'])
            ->assertRedirect(route('students.show', $enrollment->student));

        $this->assertSame(EnrollmentStatus::Withdrawn, $enrollment->fresh()->status);
        $this->assertSame('Otra vez', $enrollment->fresh()->withdrawal_reason);
    }

    public function test_inactive_account_cannot_withdraw_or_reenter(): void
    {
        $admin = $this->administrator();
        $active = $this->activeEnrollment();
        $withdrawn = Enrollment::factory()->withdrawn()->create();
        $admin->is_active = false;
        $admin->save();

        $this->actingAs($admin)->patch(route('enrollments.withdraw', $active), ['withdrawn_on' => now()->toDateString()])
            ->assertRedirect('/login');
        $this->assertGuest();

        $this->actingAs($admin)->patch(route('enrollments.reenter', $withdrawn))->assertRedirect('/login');

        $this->assertSame(EnrollmentStatus::Enrolled, $active->fresh()->status);
        $this->assertSame(EnrollmentStatus::Withdrawn, $withdrawn->fresh()->status);
    }

    public function test_withdraw_and_reenter_actions_are_wired_in_the_history_view(): void
    {
        $admin = $this->administrator();
        $withdrawn = Enrollment::factory()->withdrawn()->create();

        $this->actingAs($admin)->get(route('students.show', $withdrawn->student))->assertOk()
            ->assertSee('Reingresar')
            ->assertSee('href="'.route('enrollments.reenter.form', $withdrawn).'"', false)
            ->assertDontSee('name="_method" value="PATCH"', false)
            ->assertDontSee('action="'.route('enrollments.reenter', $withdrawn).'"', false);
    }

    public function test_withdraw_form_of_an_already_withdrawn_enrollment_redirects_to_the_student_with_an_error(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->withdrawn()->create();

        $this->actingAs($admin)->get(route('enrollments.withdraw.form', $enrollment))
            ->assertRedirect(route('students.show', $enrollment->student))
            ->assertSessionHasErrors(['enrollment' => 'La matrícula ya está retirada.']);
    }

    public function test_reenter_form_shows_the_withdrawal_data_the_warning_and_both_buttons(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->withdrawn()->create([
            'enrolled_on' => '2026-02-03',
            'withdrawn_on' => '2026-05-20',
            'withdrawal_reason' => 'Cambio de <ciudad>',
        ]);

        $this->actingAs($admin)->get(route('enrollments.reenter.form', $enrollment))->assertOk()
            ->assertSee('Reingresar | Tesorería IHER')
            ->assertSee('alt="IHER, Instituto Hondureño de Educación por Radio"', false)
            ->assertSee($enrollment->student->first_names)
            ->assertSee((string) $enrollment->academicYear->year)
            ->assertSee($enrollment->grade->name)
            ->assertSee('20/05/2026')
            ->assertSee('Cambio de &lt;ciudad&gt;', false)
            ->assertSee('Al reingresar se borrarán la fecha y el motivo del retiro.')
            ->assertSee('Confirmar reingreso')
            ->assertSee('Cancelar')
            ->assertSee('action="'.route('enrollments.reenter', $enrollment).'"', false)
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertSee(route('students.show', $enrollment->student), false);

        $this->assertSame(EnrollmentStatus::Withdrawn, $enrollment->fresh()->status);
    }

    public function test_reenter_form_of_an_enrolled_enrollment_redirects_to_the_student_with_an_error(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->activeEnrollment();

        $this->actingAs($admin)->get(route('enrollments.reenter.form', $enrollment))
            ->assertRedirect(route('students.show', $enrollment->student))
            ->assertSessionHasErrors(['enrollment' => 'La matrícula no está retirada.']);
    }
}
