<?php

namespace Database\Factories;

use App\Enums\DocumentRequestStatus;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\DocumentRequest;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Por defecto es una solicitud Pendiente con su concepto, cargo (sin matrícula)
 * y recibo emitido que lo paga, todos de la misma persona.
 *
 * @extends Factory<DocumentRequest>
 */
class DocumentRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'charge_concept_id' => ChargeConcept::factory()->other()->state(['public_price' => '150.00']),
            'charge_id' => fn (array $attributes): int => Charge::factory()->create([
                'student_id' => $attributes['student_id'],
                'charge_concept_id' => $attributes['charge_concept_id'],
                'amount' => '150.00',
                'quantity' => 1,
                'unit_price' => '150.00',
            ])->getKey(),
            'receipt_id' => fn (array $attributes): int => Receipt::factory()
                ->paying([[Charge::query()->findOrFail($attributes['charge_id']), '150.00']])
                ->create()->getKey(),
            'declared_year' => 2003,
            'declared_grade' => 'Tercer curso',
            'declared_career' => null,
            'notes' => null,
            'payer_name' => null,
            'payer_dni' => null,
            'status' => DocumentRequestStatus::PendingVerification->value,
            'created_by' => User::factory(),
        ];
    }

    public function verified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => DocumentRequestStatus::Verified->value,
            'verified_at' => now(),
            'verified_by' => User::factory(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => DocumentRequestStatus::Rejected->value,
            'verified_at' => now(),
            'verified_by' => User::factory(),
            'rejection_reason' => 'No hay registro de estudios.',
        ]);
    }

    public function delivered(): static
    {
        return $this->verified()->state(fn (array $attributes): array => [
            'status' => DocumentRequestStatus::Delivered->value,
            'delivered_at' => now(),
            'delivered_by' => User::factory(),
        ]);
    }
}
