<?php

namespace Database\Seeders;

use App\Enums\ChargeConceptKind;
use App\Enums\PaymentMethod;
use App\Models\AcademicYear;
use App\Models\Career;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Fee;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Shift;
use App\Models\Student;
use App\Models\User;
use App\Services\EnrollmentChargeGenerator;
use App\Services\PaymentRegistrar;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Datos de demostración: borra los datos académicos y financieros locales y
 * crea un año completo con estudiantes, matrículas, tarifas, cargos y pagos.
 *
 * No se ejecuta con `php artisan db:seed`; hay que invocarlo por su clase y
 * solo funciona en local o testing.
 */
class DemoDataSeeder extends Seeder
{
    private const DEMO_YEAR = 2026;

    private const ENROLLED_ON = '2026-02-02';

    private const BASIC_GRADES = ['Primero', 'Segundo', 'Tercero', 'Cuarto', 'Quinto', 'Sexto', 'Séptimo', 'Octavo', 'Noveno'];

    private const THREE_SECTION_GRADES = ['Primero', 'Cuarto', 'Séptimo'];

    private const HUMANITIES = 'Bachiller en Ciencias y Humanidades';

    private const INFORMATICS = 'BTP en Informática';

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoDataSeeder solo puede ejecutarse en local o testing.');
        }

        $admin = User::role('Administrador')->orderBy('id')->first()
            ?? User::query()->orderBy('id')->first();

        if ($admin === null) {
            throw new RuntimeException('No hay ningún usuario para registrar los cobros. Cree el administrador inicial primero.');
        }

        $this->resetDomainData();

        $year = AcademicYear::query()->create(['year' => self::DEMO_YEAR, 'is_active' => true]);
        $grades = $this->createGrades();
        $careers = $this->createCareers();
        $shifts = $this->createShifts();
        $sections = $this->createSections();

        $concepts = $this->createChargeConcepts();
        $this->createFees($year, $grades, $careers, $concepts);
        $students = $this->createStudentsAndEnrollments($year, $grades, $careers, $shifts, $sections);
        $this->createCharges($admin);
        $receipts = $this->registerPayments($admin);

        $this->command?->info(sprintf(
            'Listo: %d estudiantes, %d matrículas, %d cargos y %d recibos de %d.',
            $students,
            $students,
            Charge::query()->count(),
            $receipts,
            self::DEMO_YEAR,
        ));
    }

    /**
     * Vacía las tablas académicas y financieras, sin tocar usuarios ni permisos.
     */
    private function resetDomainData(): void
    {
        $tables = [
            'payments',
            'receipts',
            'charges',
            'enrollment_proposals',
            'enrollments',
            'students',
            'fees',
            'charge_concepts',
            'sections',
            'shifts',
            'careers',
            'grades',
            'academic_years',
        ];

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($tables as $table) {
                DB::table($table)->truncate();
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        DB::table('receipt_counters')->updateOrInsert(
            ['id' => 1],
            ['last_number' => 0, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    /**
     * @return array<string, Grade>
     */
    private function createGrades(): array
    {
        $names = [...self::BASIC_GRADES, 'Décimo', 'Undécimo', 'Duodécimo'];
        $grades = [];

        foreach ($names as $index => $name) {
            $grades[$name] = Grade::query()->create([
                'name' => $name,
                'sort_order' => $index + 1,
                'is_active' => true,
                'is_final' => $name === 'Duodécimo',
            ]);
        }

        foreach ($names as $index => $name) {
            if ($index < count($names) - 1) {
                $grades[$name]->update(['next_grade_id' => $grades[$names[$index + 1]]->getKey()]);
            }
        }

        return $grades;
    }

    /**
     * @return array<string, Career>
     */
    private function createCareers(): array
    {
        return [
            self::HUMANITIES => Career::query()->create(['name' => self::HUMANITIES, 'is_active' => true]),
            self::INFORMATICS => Career::query()->create(['name' => self::INFORMATICS, 'is_active' => true]),
        ];
    }

    /**
     * @return array<string, Shift>
     */
    private function createShifts(): array
    {
        return [
            'Mañana' => Shift::query()->create(['name' => 'Mañana', 'is_active' => true]),
            'Tarde' => Shift::query()->create(['name' => 'Tarde', 'is_active' => true]),
        ];
    }

    /**
     * @return array<string, Section>
     */
    private function createSections(): array
    {
        $sections = [];

        foreach (['A', 'B', 'C'] as $name) {
            $sections[$name] = Section::query()->create(['name' => $name, 'is_active' => true]);
        }

        return $sections;
    }

    /**
     * @return array<string, ChargeConcept>
     */
    private function createChargeConcepts(): array
    {
        $concepts = [
            'Matrícula' => ChargeConcept::query()->create(['name' => 'Matrícula', 'kind' => ChargeConceptKind::Enrollment]),
            'Libros' => ChargeConcept::query()->create(['name' => 'Libros', 'kind' => ChargeConceptKind::Books]),
            'Mensualidad' => ChargeConcept::query()->create(['name' => 'Mensualidad', 'kind' => ChargeConceptKind::Monthly]),
        ];

        foreach (['Uniforme', 'Constancia', 'TES'] as $name) {
            $concepts[$name] = ChargeConcept::query()->create(['name' => $name, 'kind' => ChargeConceptKind::Other]);
        }

        return $concepts;
    }

    /**
     * @param  array<string, Grade>  $grades
     * @param  array<string, Career>  $careers
     * @param  array<string, ChargeConcept>  $concepts
     */
    private function createFees(AcademicYear $year, array $grades, array $careers, array $concepts): void
    {
        $amounts = ['Matrícula' => '800.00', 'Libros' => '1200.00', 'Mensualidad' => '900.00'];
        $targets = [];

        foreach (self::BASIC_GRADES as $gradeName) {
            $targets[] = [$gradeName, null];
        }

        foreach (['Décimo', 'Undécimo'] as $gradeName) {
            $targets[] = [$gradeName, self::HUMANITIES];
            $targets[] = [$gradeName, self::INFORMATICS];
        }

        $targets[] = ['Duodécimo', self::INFORMATICS];

        foreach ($targets as [$gradeName, $careerName]) {
            foreach ($amounts as $conceptName => $amount) {
                Fee::query()->create([
                    'academic_year_id' => $year->getKey(),
                    'grade_id' => $grades[$gradeName]->getKey(),
                    'career_id' => $careerName === null ? null : $careers[$careerName]->getKey(),
                    'charge_concept_id' => $concepts[$conceptName]->getKey(),
                    'amount' => $amount,
                    'is_active' => true,
                ]);
            }
        }
    }

    /**
     * @param  array<string, Grade>  $grades
     * @param  array<string, Career>  $careers
     * @param  array<string, Shift>  $shifts
     * @param  array<string, Section>  $sections
     */
    private function createStudentsAndEnrollments(
        AcademicYear $year,
        array $grades,
        array $careers,
        array $shifts,
        array $sections,
    ): int {
        $groups = [];

        foreach (self::BASIC_GRADES as $index => $gradeName) {
            if (in_array($gradeName, self::THREE_SECTION_GRADES, true)) {
                $groups[] = [$gradeName, null, 'A', 'Mañana', 15];
                $groups[] = [$gradeName, null, 'B', 'Tarde', 15];
                $groups[] = [$gradeName, null, 'C', 'Mañana', 15];
            } else {
                $groups[] = [$gradeName, null, 'A', $index % 2 === 0 ? 'Mañana' : 'Tarde', 20];
            }
        }

        $groups[] = ['Décimo', self::HUMANITIES, 'A', 'Mañana', 20];
        $groups[] = ['Décimo', self::INFORMATICS, 'B', 'Tarde', 20];
        $groups[] = ['Undécimo', self::HUMANITIES, 'A', 'Mañana', 20];
        $groups[] = ['Undécimo', self::INFORMATICS, 'B', 'Tarde', 20];
        $groups[] = ['Duodécimo', self::INFORMATICS, 'A', 'Mañana', 20];

        $total = 0;

        foreach ($groups as [$gradeName, $careerName, $sectionName, $shiftName, $count]) {
            for ($i = 0; $i < $count; $i++) {
                $student = Student::factory()->create();

                Enrollment::query()->create([
                    'student_id' => $student->getKey(),
                    'academic_year_id' => $year->getKey(),
                    'grade_id' => $grades[$gradeName]->getKey(),
                    'career_id' => $careerName === null ? null : $careers[$careerName]->getKey(),
                    'shift_id' => $shifts[$shiftName]->getKey(),
                    'section_id' => $sections[$sectionName]->getKey(),
                    'enrolled_on' => self::ENROLLED_ON,
                ]);

                $total++;
            }
        }

        return $total;
    }

    private function createCharges(User $admin): void
    {
        $generator = app(EnrollmentChargeGenerator::class);

        foreach (Enrollment::query()->get() as $enrollment) {
            $plan = $generator->generate($enrollment, $admin);

            if ($plan->errors !== []) {
                throw new RuntimeException('No se pudieron generar los cargos: '.implode(' ', $plan->errors));
            }
        }
    }

    /**
     * Cobra a cada estudiante un porcentaje aleatorio de su total (0–100 %).
     */
    private function registerPayments(User $admin): int
    {
        $registrar = app(PaymentRegistrar::class);
        $receipts = 0;

        foreach (Enrollment::query()->with('student')->get() as $enrollment) {
            $charges = Charge::query()
                ->where('enrollment_id', $enrollment->getKey())
                ->orderBy('id')
                ->get(['id', 'amount']);

            $total = '0.00';

            foreach ($charges as $charge) {
                $total = bcadd($total, (string) $charge->amount, 2);
            }

            $percent = random_int(0, 20) * 5;
            $remaining = bcdiv(bcmul($total, (string) $percent, 4), '100', 2);

            if (bccomp($remaining, '0.00', 2) <= 0) {
                continue;
            }

            $amounts = [];

            foreach ($charges as $charge) {
                if (bccomp($remaining, '0.00', 2) <= 0) {
                    break;
                }

                $pending = (string) $charge->amount;
                $amount = bccomp($remaining, $pending, 2) >= 0 ? $pending : $remaining;

                if (bccomp($amount, '0.00', 2) > 0) {
                    $amounts[$charge->getKey()] = $amount;
                    $remaining = bcsub($remaining, $amount, 2);
                }
            }

            if ($amounts === []) {
                continue;
            }

            $registrar->register(
                $enrollment->student,
                $amounts,
                PaymentMethod::Cash,
                null,
                (string) Str::uuid(),
                $admin,
            );

            $receipts++;
        }

        return $receipts;
    }
}
