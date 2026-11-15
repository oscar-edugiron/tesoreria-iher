<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\ChargeConcept;
use App\Models\Fee;
use App\Models\Grade;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fee>
 */
class FeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'grade_id' => Grade::factory(),
            'career_id' => null,
            'charge_concept_id' => ChargeConcept::factory(),
            'amount' => number_format(fake()->numberBetween(1000, 500000) / 100, 2, '.', ''),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the item is deactivated.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
