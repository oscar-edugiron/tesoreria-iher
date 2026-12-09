<?php

namespace Database\Factories;

use App\Models\Career;
use App\Models\Grade;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Career>
 */
class CareerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'is_active' => true,
        ];
    }

    /**
     * Carrera que se ofrece en los grados indicados (que pasan a exigir
     * carrera) y egresa en `$finalGrade`, si se indica.
     *
     * @param  iterable<Grade>  $grades
     */
    public function offeredIn(iterable $grades, ?Grade $finalGrade = null): static
    {
        return $this->afterCreating(function (Career $career) use ($grades, $finalGrade): void {
            foreach ($grades as $grade) {
                $grade->forceFill(['requires_career' => true])->save();
                $career->grades()->syncWithoutDetaching([$grade->getKey()]);
            }

            if ($finalGrade !== null) {
                $career->forceFill(['final_grade_id' => $finalGrade->getKey()])->save();
            }
        });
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
