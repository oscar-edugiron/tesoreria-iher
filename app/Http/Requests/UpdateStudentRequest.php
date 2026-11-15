<?php

namespace App\Http\Requests;

use App\Models\Student;

class UpdateStudentRequest extends StudentRequest
{
    protected function currentStudent(): ?Student
    {
        return $this->route('student');
    }
}
