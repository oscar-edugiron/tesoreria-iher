<?php

namespace Database\Factories;

use App\Enums\ChargeConceptKind;
use App\Enums\ChargeConceptPublicUse;
use App\Models\ChargeConcept;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChargeConcept>
 */
class ChargeConceptFactory extends Factory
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
            'kind' => ChargeConceptKind::Other,
            'is_active' => true,
        ];
    }

    /**
     * Concepto de tipo Matrícula.
     */
    public function enrollment(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => ChargeConceptKind::Enrollment]);
    }

    /**
     * Concepto de tipo Mensualidad.
     */
    public function monthly(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => ChargeConceptKind::Monthly]);
    }

    /**
     * Concepto de tipo Libros.
     */
    public function books(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => ChargeConceptKind::Books]);
    }

    /**
     * Concepto de tipo Otro (puede haber varios).
     */
    public function other(): static
    {
        return $this->state(fn (array $attributes) => ['kind' => ChargeConceptKind::Other]);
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

    /**
     * Producto de venta al público (tipo Otro, con precio).
     */
    public function forSale(string $price = '100.00'): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ChargeConceptKind::Other,
            'public_price' => $price,
            'public_use' => ChargeConceptPublicUse::Sale,
        ]);
    }

    /**
     * Documento que se cobra en certificaciones (tipo Otro, con precio).
     */
    public function forDocumentRequest(string $price = '150.00'): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ChargeConceptKind::Other,
            'public_price' => $price,
            'public_use' => ChargeConceptPublicUse::DocumentRequest,
        ]);
    }
}
