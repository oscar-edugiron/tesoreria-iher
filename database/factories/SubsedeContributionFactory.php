<?php

namespace Database\Factories;

use App\Enums\ReceiptStatus;
use App\Enums\SubsedeContributionConcept;
use App\Models\AcademicYear;
use App\Models\Subsede;
use App\Models\SubsedeContribution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Por defecto es una entrega emitida de matrícula. Su número es el siguiente
 * al mayor existente y al del contador, y el contador se mantiene al día para
 * que las entregas de prueba convivan con las que registra el servicio.
 *
 * @extends Factory<SubsedeContribution>
 */
class SubsedeContributionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fn (): int => max((int) SubsedeContribution::query()->max('number'), (int) DB::table('subsede_contribution_counters')->value('last_number')) + 1,
            'subsede_id' => Subsede::factory(),
            'subsede_name' => fn (array $attributes): string => Subsede::query()->findOrFail($attributes['subsede_id'])->name,
            'academic_year_id' => AcademicYear::factory(),
            'concept' => SubsedeContributionConcept::Enrollment->value,
            'months' => null,
            'students_count' => 10,
            'amount' => '1000.00',
            'delivered_by' => fake()->name(),
            'received_at' => now(),
            'received_by' => User::factory(),
            'received_by_name' => fn (array $attributes): string => User::query()->findOrFail($attributes['received_by'])->name,
            'notes' => null,
            'status' => ReceiptStatus::Issued->value,
            'voided_at' => null,
            'voided_by' => null,
            'voided_by_name' => null,
            'void_reason' => null,
            'submission_token' => fn (): string => (string) Str::uuid(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (SubsedeContribution $contribution): void {
            DB::table('subsede_contribution_counters')->where('id', 1)->where('last_number', '<', $contribution->number)->update(['last_number' => $contribution->number]);
        });
    }

    /**
     * Entrega de libros.
     */
    public function books(): static
    {
        return $this->state(fn (array $attributes): array => ['concept' => SubsedeContributionConcept::Books->value]);
    }

    /**
     * Aporte de mensualidad de los meses indicados (2 a 11).
     *
     * @param  list<int>  $months
     */
    public function monthly(array $months = [2]): static
    {
        return $this->state(fn (array $attributes): array => [
            'concept' => SubsedeContributionConcept::MonthlyContribution->value,
            'months' => SubsedeContribution::normalizeMonths($months),
        ]);
    }

    /**
     * Entrega anulada.
     */
    public function voided(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ReceiptStatus::Voided->value,
            'voided_at' => now(),
            'voided_by' => User::factory(),
            'voided_by_name' => fn (array $attributes): string => User::query()->findOrFail($attributes['voided_by'])->name,
            'void_reason' => fake()->sentence(),
        ]);
    }
}
