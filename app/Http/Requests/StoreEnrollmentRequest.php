<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use App\Models\Student;

class StoreEnrollmentRequest extends EnrollmentRequest
{
    protected function currentStudent(): Student
    {
        /** @var Student */
        return $this->route('student');
    }

    protected function currentEnrollment(): ?Enrollment
    {
        return null;
    }
}
