<?php

namespace App\Http\Requests;

use App\Models\Student;

class StoreStudentRequest extends StudentRequest
{
    protected function currentStudent(): ?Student
    {
        return null;
    }
}
