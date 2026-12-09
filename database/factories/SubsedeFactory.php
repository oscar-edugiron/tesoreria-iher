<?php

namespace Database\Factories;

use App\Models\Subsede;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subsede>
 */
class SubsedeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city().' '.fake()->unique()->numberBetween(1, 9999),
            'municipality' => null,
            'treasurer_name' => null,
            'phone' => null,
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the item is deactivated.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }
}
