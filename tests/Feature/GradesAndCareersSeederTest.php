<?php

namespace Tests\Feature;

use App\Models\Career;
use App\Models\Grade;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\GradesAndCareersSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillingScenario;
use Tests\TestCase;

class GradesAndCareersSeederTest extends TestCase
{
    use BillingScenario;
    use LazilyRefreshDatabase;

    private const GRADES = ['Primero', 'Segundo', 'Tercero', 'Cuarto', 'Quinto', 'Sexto', 'Séptimo', 'Octavo', 'Noveno', 'Décimo', 'Undécimo', 'Duodécimo'];

    public function test_it_registers_the_twelve_grades_in_order_with_their_progression(): void
    {
        $this->seed(GradesAndCareersSeeder::class);

        $grades = Grade::orderBy('sort_order')->get();

        $this->assertSame(self::GRADES, $grades->pluck('name')->all());
        $this->assertSame(range(1, 12), $grades->pluck('sort_order')->all());
        $this->assertTrue($grades->every(fn (Grade $grade): bool => $grade->is_active));

        foreach ($grades->take(11) as $index => $grade) {
            $this->assertSame($grades[$index + 1]->id, $grade->next_grade_id, "{$grade->name} debe pasar a {$grades[$index + 1]->name}");
            $this->assertFalse($grade->is_final);
        }

        $this->assertNull($grades->last()->next_grade_id);
        $this->assertTrue($grades->last()->is_final);
    }

    public function test_only_undecimo_and_duodecimo_require_a_career(): void
    {
        $this->seed(GradesAndCareersSeeder::class);

        $this->assertEqualsCanonicalizing(['Undécimo', 'Duodécimo'], Grade::where('requires_career', true)->pluck('name')->all());
        $this->assertFalse(Grade::where('name', 'Décimo')->value('requires_career'));
    }

    public function test_it_registers_the_four_careers_with_their_grades_and_final_grade(): void
    {
        $this->seed(GradesAndCareersSeeder::class);

        $expected = [
            'Bachillerato en Administración de Empresas' => [['Undécimo', 'Duodécimo'], 'Duodécimo'],
            'Bachillerato en Ciencias y Humanidades' => [['Undécimo'], 'Undécimo'],
            'Bachillerato Técnico Profesional en Contaduría y Finanzas' => [['Undécimo', 'Duodécimo'], 'Duodécimo'],
            'Bachillerato Técnico Profesional en Informática' => [['Undécimo', 'Duodécimo'], 'Duodécimo'],
        ];

        $this->assertSame(4, Career::count());

        foreach ($expected as $name => [$gradeNames, $finalGrade]) {
            $career = Career::where('name', $name)->with(['grades', 'finalGrade'])->firstOrFail();

            $this->assertTrue($career->is_active);
            $this->assertEqualsCanonicalizing($gradeNames, $career->grades->pluck('name')->all(), $name);
            $this->assertSame($finalGrade, $career->finalGrade->name, $name);
        }
    }

    public function test_running_it_twice_does_not_duplicate(): void
    {
        $this->seed(GradesAndCareersSeeder::class);
        $this->seed(GradesAndCareersSeeder::class);

        $this->assertSame(12, Grade::count());
        $this->assertSame(4, Career::count());
        $this->assertSame(7, DB::table('career_grade')->count());
    }

    public function test_it_does_not_touch_an_academic_organization_already_configured(): void
    {
        $scenario = $this->billingScenario();
        $tables = ['grades', 'careers', 'career_grade', 'enrollments', 'fees', 'charges'];
        $snapshot = fn (): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->all()])->all();
        $before = $snapshot();

        $this->seed(GradesAndCareersSeeder::class);

        $this->assertEquals($before, $snapshot());
        $this->assertNotNull($scenario['enrollment']);
    }

    public function test_the_database_seeder_loads_them(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(12, Grade::count());
        $this->assertSame(4, Career::count());
    }

    public function test_the_catalog_screens_show_the_seeded_organization(): void
    {
        $this->seed(GradesAndCareersSeeder::class);
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('catalogs.index', 'grades'))->assertOk()
            ->assertSee('Undécimo')
            ->assertSee('Duodécimo')
            ->assertSee('Obligatoria');

        $this->actingAs($admin)->get(route('catalogs.index', 'careers'))->assertOk()
            ->assertSee('Bachillerato en Ciencias y Humanidades')
            ->assertSee('Bachillerato Técnico Profesional en Informática');
    }
}
