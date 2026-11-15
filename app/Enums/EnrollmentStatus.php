<?php

namespace App\Enums;

enum EnrollmentStatus: string
{
    case Enrolled = 'Matriculado';
    case Withdrawn = 'Retirado';
}
