<?php

namespace Database\Seeders;

use App\Models\Career;
use App\Models\Grade;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Grados y carreras oficiales del IHER (especificación 10, «Organización
 * académica precargada»), definidos por el responsable del proyecto el 13 de
 * diciembre de 2026. De Primero a Décimo no se lleva carrera; Undécimo y
 * Duodécimo sí. Ciencias y Humanidades dura un año (egresa en Undécimo) y las
 * demás carreras, dos (egresan en Duodécimo).
 *
 * Solo actúa en una instalación nueva: si ya hay algún grado o alguna carrera,
 * no crea ni modifica nada, para no alterar una organización ya configurada
 * ni las matrículas que dependen de ella.
 */
class GradesAndCareersSeeder extends Seeder
{
    /**
     * Grados en orden; los que exigen carrera van marcados con true.
     *
     * @var array<string, bool>
     */
    public const GRADES = [
        'Primero' => false,
        'Segundo' => false,
        'Tercero' => false,
        'Cuarto' => false,
        'Quinto' => false,
        'Sexto' => false,
        'Séptimo' => false,
        'Octavo' => false,
        'Noveno' => false,
        'Décimo' => false,
        'Undécimo' => true,
        'Duodécimo' => true,
    ];

    /**
     * Carreras con los grados en que se ofrecen; el último es el de egreso.
     *
     * @var array<string, list<string>>
     */
    public const CAREERS = [
        'Bachillerato en Administración de Empresas' => ['Undécimo', 'Duodécimo'],
        'Bachillerato en Ciencias y Humanidades' => ['Undécimo'],
        'Bachillerato Técnico Profesional en Contaduría y Finanzas' => ['Undécimo', 'Duodécimo'],
        'Bachillerato Técnico Profesional en Informática' => ['Undécimo', 'Duodécimo'],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (Grade::query()->exists() || Career::query()->exists()) {
            return;
        }

        DB::transaction(function (): void {
            $grades = [];
            $order = 1;

            foreach (self::GRADES as $name => $requiresCareer) {
                $grades[$name] = Grade::query()->create([
                    'name' => $name,
                    'sort_order' => $order++,
                    'is_active' => true,
                    'is_final' => false,
                    'requires_career' => $requiresCareer,
                ]);
            }

            $names = array_keys(self::GRADES);

            foreach ($names as $index => $name) {
                $next = $names[$index + 1] ?? null;
                $grades[$name]->update($next === null
                    ? ['next_grade_id' => null, 'is_final' => true]
                    : ['next_grade_id' => $grades[$next]->id]);
            }

            foreach (self::CAREERS as $name => $gradeNames) {
                $career = Career::query()->create([
                    'name' => $name,
                    'is_active' => true,
                    'final_grade_id' => $grades[$gradeNames[array_key_last($gradeNames)]]->id,
                ]);

                $career->grades()->attach(array_map(fn (string $grade): int => $grades[$grade]->id, $gradeNames));
            }
        });
    }
}
