<?php

namespace App\Enums;

enum SubsedeContributionConcept: string
{
    case Enrollment = 'Matrícula';
    case Books = 'Libros';
    case MonthlyContribution = 'Aporte de mensualidad';

    /**
     * Solo el aporte de mensualidad indica los meses que cubre.
     */
    public function requiresMonths(): bool
    {
        return $this === self::MonthlyContribution;
    }
}
