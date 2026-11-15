<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use App\Models\Student;

class UpdateEnrollmentRequest extends EnrollmentRequest
{
    protected function currentStudent(): Student
    {
        return $this->currentEnrollment()->student;
    }

    protected function currentEnrollment(): Enrollment
    {
        /** @var Enrollment */
        return $this->route('enrollment');
    }
}
