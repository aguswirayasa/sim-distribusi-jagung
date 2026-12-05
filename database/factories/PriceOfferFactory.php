<?php

namespace Database\Factories;

use App\Enums\OfferStatus;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * `total_amount` is always the order's qty × price_per_kg.
 *
 * @extends Factory<PriceOffer>
 */
class PriceOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory()->ditawarkan(),
            'price_per_kg' => (string) (fake()->numberBetween(96, 120) * 50).'.00',
            'total_amount' => fn (array $attributes) => bcmul(
                (string) Order::findOrFail($attributes['order_id'])->qty_kg,
                (string) $attributes['price_per_kg'],
                2,
            ),
            'valid_until' => now()->addDays(2)->toDateString(),
            'status' => OfferStatus::Pending,
            'admin_note' => null,
            'reject_reason' => null,
            'responded_at' => null,
            'offered_by' => User::factory()->admin(),
        ];
    }

    public function price(string $perKg): static
    {
        return $this->state(['price_per_kg' => $perKg]);
    }

    public function accepted(): static
    {
        return $this->state(['status' => OfferStatus::Accepted, 'responded_at' => now()]);
    }

    public function rejected(?string $reason = 'Harga terlalu tinggi'): static
    {
        return $this->state([
            'status' => OfferStatus::Rejected,
            'reject_reason' => $reason,
            'responded_at' => now(),
        ]);
    }

    public function superseded(): static
    {
        return $this->state(['status' => OfferStatus::Superseded]);
    }

    public function expired(): static
    {
        return $this->state([
            'status' => OfferStatus::Expired,
            'valid_until' => now()->subDays(3)->toDateString(),
        ]);
    }
}
