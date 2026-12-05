<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to half of the order total.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory()->disetujui(),
            'paid_at' => now()->toDateString(),
            'amount' => fn (array $attributes) => bcdiv(
                (string) Order::findOrFail($attributes['order_id'])->total_amount,
                '2',
                2,
            ),
            'bank_name' => fake()->randomElement(['BRI', 'BNI', 'Mandiri', 'BCA']),
            'reference_no' => fake()->numerify('TRF##########'),
            'proof_path' => null,
            'notes' => null,
            'recorded_by' => User::factory()->admin(),
        ];
    }

    public function amount(int|string $rupiah): static
    {
        return $this->state(['amount' => $rupiah]);
    }

    /** Pays whatever the order total is. */
    public function full(): static
    {
        return $this->state([
            'amount' => fn (array $attributes) => (string) Order::findOrFail($attributes['order_id'])->total_amount,
        ]);
    }
}
