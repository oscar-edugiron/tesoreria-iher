<?php

namespace Database\Factories;

use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dni' => fake()->unique()->numerify('#############'),
            'first_names' => fake()->firstName().' '.fake()->firstName(),
            'last_names' => fake()->lastName().' '.fake()->lastName(),
            'birth_date' => fake()->dateTimeBetween('-30 years', '-15 years')->format('Y-m-d'),
            'phone' => fake()->numerify('####-####'),
            'address' => fake()->streetAddress(),
        ];
    }

    /**
     * Indicate that the student has no DNI.
     */
    public function withoutDni(): static
    {
        return $this->state(fn (array $attributes) => [
            'dni' => null,
        ]);
    }
}
