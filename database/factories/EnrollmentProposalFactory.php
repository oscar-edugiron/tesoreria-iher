<?php

namespace Database\Factories;

use App\Enums\ProposalDecision;
use App\Enums\ProposalStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\EnrollmentProposal;
use App\Models\Grade;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EnrollmentProposal>
 */
class EnrollmentProposalFactory extends Factory
{
    /**
     * Propuesta de matricular, en estado «Propuesta». El estudiante se toma
     * de la matrícula de origen.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_enrollment_id' => Enrollment::factory(),
            'student_id' => fn (array $attributes) => Enrollment::query()->findOrFail($attributes['source_enrollment_id'])->student_id,
            'target_academic_year_id' => AcademicYear::factory(),
            'grade_id' => Grade::factory(),
            'career_id' => null,
            'shift_id' => null,
            'section_id' => null,
            'decision' => ProposalDecision::Enroll,
            'status' => ProposalStatus::Proposed,
            'notes' => null,
            'manually_set' => false,
            'created_by' => User::factory(),
        ];
    }

    public function discarded(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ProposalStatus::Discarded]);
    }

    public function doesNotContinue(): static
    {
        return $this->state(fn (array $attributes) => ['decision' => ProposalDecision::DoesNotContinue]);
    }

    /**
     * Confirmada sin matrícula creada (por ejemplo «No continúa»).
     */
    public function confirmed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProposalStatus::Confirmed,
            'confirmed_at' => now(),
            'confirmed_by' => User::factory(),
        ]);
    }
}
