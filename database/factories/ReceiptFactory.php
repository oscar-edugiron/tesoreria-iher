<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Por defecto es un recibo emitido sin líneas. Su número es el siguiente al
 * mayor existente y al del contador, y el contador se mantiene al día para
 * que los recibos de prueba convivan con los que emite el cobro.
 *
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fn (): int => max((int) Receipt::query()->max('number'), (int) DB::table('receipt_counters')->value('last_number')) + 1,
            'student_id' => Student::factory(),
            'student_name' => fn (array $attributes): string => $this->studentOf($attributes)->first_names.' '.$this->studentOf($attributes)->last_names,
            'student_dni' => fn (array $attributes): ?string => $this->studentOf($attributes)->dni,
            'issued_at' => now(),
            'total' => '100.00',
            'payment_method' => PaymentMethod::Cash->value,
            'payment_reference' => null,
            'received_by' => User::factory(),
            'received_by_name' => fn (array $attributes): string => User::query()->findOrFail($attributes['received_by'])->name,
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
        return $this->afterCreating(function (Receipt $receipt): void {
            DB::table('receipt_counters')->where('id', 1)->where('last_number', '<', $receipt->number)->update(['last_number' => $receipt->number]);
        });
    }

    /**
     * Recibo con una línea por cada par [cargo, monto]; el total es su suma y
     * el estudiante es el dueño del primer cargo.
     *
     * @param  list<array{0: Charge, 1: string}>  $lines
     */
    public function paying(array $lines): static
    {
        $total = '0.00';

        foreach ($lines as [, $amount]) {
            $total = bcadd($total, $amount, 2);
        }

        return $this
            ->state(fn (array $attributes): array => ['student_id' => $lines[0][0]->student_id, 'total' => $total])
            ->afterCreating(function (Receipt $receipt) use ($lines): void {
                foreach ($lines as [$charge, $amount]) {
                    Payment::factory()->create([
                        'receipt_id' => $receipt->id,
                        'charge_id' => $charge->id,
                        'description' => $charge->description,
                        'amount' => $amount,
                    ]);
                }
            });
    }

    /**
     * Recibo anulado.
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function studentOf(array $attributes): Student
    {
        return Student::query()->findOrFail($attributes['student_id']);
    }
}
