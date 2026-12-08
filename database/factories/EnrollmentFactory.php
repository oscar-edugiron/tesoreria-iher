<?php

namespace Database\Factories;

use App\Enums\EnrollmentStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'grade_id' => Grade::factory(),
            'career_id' => null,
            'shift_id' => null,
            'section_id' => null,
            'enrolled_on' => fake()->dateTimeBetween('-1 year', '-2 months')->format('Y-m-d'),
            'status' => EnrollmentStatus::Enrolled,
            'withdrawn_on' => null,
            'withdrawal_reason' => null,
        ];
    }

    /**
     * Indicate that the student withdrew from the enrollment.
     */
    public function withdrawn(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => EnrollmentStatus::Withdrawn,
            'withdrawn_on' => Carbon::parse($attributes['enrolled_on'])->addMonth()->toDateString(),
            'withdrawal_reason' => fake()->sentence(),
        ]);
    }
}
