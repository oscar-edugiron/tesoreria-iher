<?php

namespace Database\Factories;

use App\Enums\ChargeConceptKind;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Por defecto es un «otro cobro»: sin matrícula ni mes.
 *
 * @extends Factory<Charge>
 */
class ChargeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'enrollment_id' => null,
            'student_id' => function (array $attributes): int|Factory {
                return $attributes['enrollment_id'] === null
                    ? Student::factory()
                    : Enrollment::query()->findOrFail($attributes['enrollment_id'])->student_id;
            },
            'charge_concept_id' => ChargeConcept::factory()->other(),
            'month' => null,
            'description' => fake()->sentence(3),
            'amount' => number_format(fake()->numberBetween(1000, 500000) / 100, 2, '.', ''),
            'created_by' => User::factory(),
            'voided_at' => null,
            'voided_by' => null,
            'void_reason' => null,
        ];
    }

    /**
     * Mensualidad de un mes (2 a 11) de una matrícula.
     */
    public function monthly(int $month): static
    {
        return $this->state(fn (array $attributes) => [
            'enrollment_id' => Enrollment::factory(),
            // Solo puede existir un concepto de tipo Mensualidad.
            'charge_concept_id' => ChargeConcept::query()->where('kind', ChargeConceptKind::Monthly->value)->value('id')
                ?? ChargeConcept::factory()->monthly(),
            'month' => $month,
            'description' => 'Mensualidad del mes '.$month,
        ]);
    }

    /**
     * Otro cobro: sin matrícula ni mes.
     */
    public function other(): static
    {
        return $this->state(fn (array $attributes) => [
            'enrollment_id' => null,
            'charge_concept_id' => ChargeConcept::factory()->other(),
            'month' => null,
        ]);
    }

    /**
     * Cargo anulado.
     */
    public function voided(): static
    {
        return $this->state(fn (array $attributes) => [
            'voided_at' => now(),
            'voided_by' => User::factory(),
            'void_reason' => fake()->sentence(),
        ]);
    }
}
