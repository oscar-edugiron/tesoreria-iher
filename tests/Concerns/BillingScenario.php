<?php

namespace Tests\Concerns;

use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Fee;
use App\Models\Grade;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;

/**
 * Datos comunes de las pruebas de cargos: usuarios con permisos y una
 * matrícula 2027, Primero, con conceptos y tarifas completos.
 */
trait BillingScenario
{
    /**
     * Cuerpo del formulario de resultados: las filas y su cantidad (`row_count`).
     *
     * @param  array<int|string, array<string, string>>  $results
     * @return array{results: array<int|string, array<string, string>>, row_count: int}
     */
    private function resultsPayload(array $results): array
    {
        return ['results' => $results, 'row_count' => count($results)];
    }

    private function administrator(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('Administrador');
    }

    /**
     * Usuario sin rol con solo los permisos indicados.
     *
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findByName($permission, 'web'));
        }

        return $user;
    }

    /**
     * Matrícula 2027 en Primero con los tres conceptos generables activos y
     * sus tarifas: Matrícula 500.00, Libros 1250.50, Mensualidad 800.00.
     *
     * @return array{student: Student, enrollment: Enrollment, year: AcademicYear, grade: Grade, career: ?Career, concepts: array{enrollment: ChargeConcept, books: ChargeConcept, monthly: ChargeConcept}, fees: array{enrollment: Fee, books: Fee, monthly: Fee}}
     */
    private function billingScenario(?Career $career = null): array
    {
        $year = AcademicYear::factory()->create(['year' => 2027]);
        $grade = Grade::factory()->create(['name' => 'Primero']);
        $student = Student::factory()->create();
        $enrollment = Enrollment::factory()->create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'grade_id' => $grade->id,
            'career_id' => $career?->id,
        ]);

        $concepts = [
            'enrollment' => ChargeConcept::factory()->enrollment()->create(['name' => 'Matrícula']),
            'books' => ChargeConcept::factory()->books()->create(['name' => 'Libros']),
            'monthly' => ChargeConcept::factory()->monthly()->create(['name' => 'Mensualidad']),
        ];

        $amounts = ['enrollment' => '500.00', 'books' => '1250.50', 'monthly' => '800.00'];
        $fees = [];

        foreach ($concepts as $key => $concept) {
            $fees[$key] = Fee::factory()->create([
                'academic_year_id' => $year->id,
                'grade_id' => $grade->id,
                'career_id' => $career?->id,
                'charge_concept_id' => $concept->id,
                'amount' => $amounts[$key],
            ]);
        }

        return compact('student', 'enrollment', 'year', 'grade', 'career', 'concepts', 'fees');
    }
}
