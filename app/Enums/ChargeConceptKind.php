<?php

namespace App\Enums;

enum ChargeConceptKind: string
{
    case Enrollment = 'Matrícula';
    case Monthly = 'Mensualidad';
    case Books = 'Libros';
    case Other = 'Otro';

    /**
     * Solo puede existir un concepto de cada tipo distinto de «Otro».
     */
    public function isUnique(): bool
    {
        return $this !== self::Other;
    }
}
