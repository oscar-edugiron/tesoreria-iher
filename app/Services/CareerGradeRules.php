<?php

namespace App\Services;

use App\Enums\AcademicResult;
use App\Models\Career;
use App\Models\Enrollment;
use App\Models\Grade;

/**
 * Reglas de la especificación 10: qué carrera admite cada grado y en qué
 * grado egresa un aprobado. Es el único sitio donde viven; las pantallas de
 * matrícula, el cierre de año y las propuestas lo consultan.
 */
class CareerGradeRules
{
    /**
     * Motivo por el que una matrícula en `$grade` no admite `$career`, o null
     * si cumple la regla. Un grado sin `requires_career` no admite carrera; uno
     * que la exige la pide y debe ofrecerla.
     */
    public function violation(?Grade $grade, ?Career $career): ?string
    {
        if ($grade === null) {
            return null;
        }

        if (! $grade->requires_career) {
            return $career === null ? null : "El grado {$grade->name} no lleva carrera.";
        }

        if ($career === null) {
            return "Seleccione la carrera para el grado {$grade->name}.";
        }

        return $this->isOffered($grade, $career) ? null : "La carrera {$career->name} no se ofrece en el grado {$grade->name}.";
    }

    /**
     * Igual que `violation()`, con el texto que se muestra al confirmar una
     * propuesta: sin carrera en un grado que la exige, «Falta elegir la carrera.».
     */
    public function proposalViolation(?Grade $grade, ?Career $career): ?string
    {
        if ($grade !== null && $grade->requires_career && $career === null) {
            return 'Falta elegir la carrera.';
        }

        return $this->violation($grade, $career);
    }

    /**
     * La carrera se ofrece en el grado. Usa la relación cargada del grado si
     * existe (evita una consulta por fila en los listados).
     */
    public function isOffered(Grade $grade, Career $career): bool
    {
        return $grade->careers->contains('id', $career->getKey());
    }

    /**
     * Un aprobado egresa, en este orden: si la carrera termina en su grado; si
     * no, si el grado es el último. SQL equivalente: `graduatesSql()`.
     */
    public function graduates(Enrollment $enrollment): bool
    {
        if ($enrollment->academic_result !== AcademicResult::Approved) {
            return false;
        }

        $career = $enrollment->career;

        return ($career !== null && $career->final_grade_id === $enrollment->grade_id) || $enrollment->grade->is_final;
    }

    /**
     * Carrera con la que avanza un estudiante hacia `$next`: se conserva solo
     * si el grado siguiente exige carrera y la ofrece; si no, va sin carrera.
     */
    public function careerForAdvance(?Career $career, Grade $next): ?int
    {
        if ($career === null || ! $next->requires_career || ! $this->isOffered($next, $career)) {
            return null;
        }

        return $career->getKey();
    }

    /**
     * Expresión SQL equivalente a `graduates()` sin el resultado académico,
     * para consultas agregadas con las tablas `enrollments`, `grades` y un
     * `LEFT JOIN careers`.
     */
    public static function graduatesSql(): string
    {
        return '(grades.is_final = 1 OR COALESCE(careers.final_grade_id = enrollments.grade_id, 0) = 1)';
    }
}
