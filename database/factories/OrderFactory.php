<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds orders in any status with consistent columns: a deal price and
 * `approved_at` from Disetujui onwards, `completed_at` for Selesai and the
 * cancel columns for Dibatalkan. Related rows (offers, shipment, payments)
 * are not created here; use their own factories with ->for($order).
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public const DEFAULT_PRICE_PER_KG = '5200.00';

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'qty_kg' => (string) (fake()->numberBetween(2, 16) * 500).'.00',
            'destination_regency' => fake()->randomElement(CustomerFactory::REGENCIES),
            'destination_address' => fake()->streetAddress(),
            'requested_date' => now()->addDays(fake()->numberBetween(3, 14))->toDateString(),
            'status' => OrderStatus::MenungguPenawaran,
            'notes' => null,
        ];
    }

    public function status(OrderStatus $status, string $pricePerKg = self::DEFAULT_PRICE_PER_KG): static
    {
        return $this->state(function () use ($status, $pricePerKg) {
            $state = ['status' => $status];

            if ($status->hasDealPrice()) {
                $state['agreed_price_per_kg'] = $pricePerKg;
                // A closure, so a later ->qty() state is still reflected.
                $state['total_amount'] = fn (array $attributes) => bcmul((string) $attributes['qty_kg'], $pricePerKg, 2);
                $state['approved_at'] = now()->subDays(2);
            }

            if ($status === OrderStatus::Selesai) {
                $state['completed_at'] = now();
            }

            if ($status === OrderStatus::Dibatalkan) {
                $state['cancelled_at'] = now();
                $state['cancel_reason'] = 'Dibatalkan (data uji)';
            }

            return $state;
        });
    }

    public function menungguPenawaran(): static
    {
        return $this->status(OrderStatus::MenungguPenawaran);
    }

    public function ditawarkan(): static
    {
        return $this->status(OrderStatus::Ditawarkan);
    }

    public function ditolakPembeli(): static
    {
        return $this->status(OrderStatus::DitolakPembeli);
    }

    public function disetujui(string $pricePerKg = self::DEFAULT_PRICE_PER_KG): static
    {
        return $this->status(OrderStatus::Disetujui, $pricePerKg);
    }

    public function dijadwalkan(string $pricePerKg = self::DEFAULT_PRICE_PER_KG): static
    {
        return $this->status(OrderStatus::Dijadwalkan, $pricePerKg);
    }

    public function dalamPengiriman(string $pricePerKg = self::DEFAULT_PRICE_PER_KG): static
    {
        return $this->status(OrderStatus::DalamPengiriman, $pricePerKg);
    }

    public function selesai(string $pricePerKg = self::DEFAULT_PRICE_PER_KG): static
    {
        return $this->status(OrderStatus::Selesai, $pricePerKg);
    }

    public function dibatalkan(): static
    {
        return $this->status(OrderStatus::Dibatalkan);
    }

    public function qty(int|float|string $kg): static
    {
        return $this->state(['qty_kg' => $kg]);
    }
}
