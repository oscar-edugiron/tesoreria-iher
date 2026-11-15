<?php

namespace Database\Factories;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\Receipt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'receipt_id' => Receipt::factory(),
            'charge_id' => Charge::factory()->other(),
            'description' => fake()->sentence(3),
            'amount' => '10.00',
        ];
    }
}
