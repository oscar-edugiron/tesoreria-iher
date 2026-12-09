<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnrollmentChargeLockTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const MESSAGE = 'No se puede cambiar el año, el grado ni la carrera de una matrícula que ya tiene cargos. Anule primero sus cargos.';

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    /**
     * Datos que no cambian nada de la matrícula salvo lo indicado.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sameData(Enrollment $enrollment, array $overrides = []): array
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

    private function enrollmentWithCharge(bool $voided = false, bool $legacyCareer = false): Enrollment
    {
        // Normalmente el grado exige carrera y la ofrece: así el bloqueo por cargos es lo único que puede rechazar el cambio.
        // La matrícula «antigua» tiene carrera en un grado que no la lleva; quitarla cumple la regla y solo la frena el bloqueo.
        $grade = $legacyCareer ? Grade::factory()->create() : Grade::factory()->requiringCareer()->create();
        $career = $legacyCareer ? Career::factory()->create() : Career::factory()->offeredIn([$grade])->create();
        $enrollment = Enrollment::factory()->create(['grade_id' => $grade->id, 'career_id' => $career->id]);
        $factory = Charge::factory()->monthly(3);
        $charge = ($voided ? $factory->voided() : $factory)->create(['enrollment_id' => $enrollment->id, 'student_id' => $enrollment->student_id]);
        $this->assertSame($enrollment->id, $charge->enrollment_id);

        return $enrollment->refresh();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function lockedFields(): array
    {
        return ['year' => ['academic_year_id'], 'grade' => ['grade_id'], 'career' => ['career_id']];
    }

    #[DataProvider('lockedFields')]
    public function test_changing_year_grade_or_career_is_rejected_when_the_enrollment_has_charges(string $field): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enrollmentWithCharge();
        $new = match ($field) {
            'academic_year_id' => AcademicYear::factory()->create()->id,
            // El grado nuevo también ofrece la carrera actual, y la carrera nueva se ofrece en el grado actual.
            'grade_id' => tap(Grade::factory()->requiringCareer()->create(), fn (Grade $grade) => $enrollment->career->grades()->attach($grade))->id,
            'career_id' => Career::factory()->offeredIn([$enrollment->grade])->create()->id,
        };

        $this->actingAs($admin)->from(route('enrollments.edit', $enrollment))
            ->put(route('enrollments.update', $enrollment), $this->sameData($enrollment, [$field => $new]))
            ->assertRedirect(route('enrollments.edit', $enrollment))
            ->assertSessionHasErrors(['academic_year_id' => self::MESSAGE]);

        $this->assertSame($enrollment->$field, $enrollment->fresh()->$field);
    }

    public function test_removing_the_career_is_also_a_change_when_the_enrollment_has_charges(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enrollmentWithCharge(legacyCareer: true);

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameData($enrollment, ['career_id' => null]))
            ->assertSessionHasErrors(['academic_year_id' => self::MESSAGE]);

        $this->assertNotNull($enrollment->fresh()->career_id);
    }

    public function test_shift_section_and_date_can_still_be_corrected_with_charges(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enrollmentWithCharge();
        $shift = Shift::factory()->create();
        $section = Section::factory()->create();

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameData($enrollment, [
            'shift_id' => $shift->id,
            'section_id' => $section->id,
            'enrolled_on' => '2026-01-20',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('students.show', $enrollment->student_id));

        $fresh = $enrollment->fresh();
        $this->assertSame($shift->id, $fresh->shift_id);
        $this->assertSame($section->id, $fresh->section_id);
        $this->assertSame('2026-01-20', $fresh->enrolled_on->toDateString());
    }

    public function test_changes_are_allowed_when_all_charges_are_voided(): void
    {
        $admin = $this->administrator();
        $enrollment = $this->enrollmentWithCharge(voided: true);
        $newYear = AcademicYear::factory()->create();
        $newGrade = Grade::factory()->create();

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameData($enrollment, ['academic_year_id' => $newYear->id, 'grade_id' => $newGrade->id, 'career_id' => null]))
            ->assertSessionHasNoErrors();

        $fresh = $enrollment->fresh();
        $this->assertSame($newYear->id, $fresh->academic_year_id);
        $this->assertSame($newGrade->id, $fresh->grade_id);
        $this->assertNull($fresh->career_id);
    }

    public function test_changes_are_allowed_when_there_are_no_charges(): void
    {
        $admin = $this->administrator();
        $enrollment = Enrollment::factory()->create();
        $newYear = AcademicYear::factory()->create();

        $this->actingAs($admin)->put(route('enrollments.update', $enrollment), $this->sameData($enrollment, ['academic_year_id' => $newYear->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($newYear->id, $enrollment->fresh()->academic_year_id);
    }

    public function test_the_edit_form_warns_only_when_the_enrollment_has_active_charges(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('enrollments.edit', $this->enrollmentWithCharge()))->assertOk()
            ->assertSee('class="aviso"', false)
            ->assertSee('no se puede cambiar el año, el grado ni la carrera', false);

        $this->actingAs($admin)->get(route('enrollments.edit', $this->enrollmentWithCharge(voided: true)))->assertOk()
            ->assertDontSee('class="aviso"', false);

        $this->actingAs($admin)->get(route('enrollments.edit', Enrollment::factory()->create()))->assertOk()
            ->assertDontSee('class="aviso"', false);
    }
}
