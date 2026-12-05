<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Without ->for($order), an order is created in the matching order status.
 * When you pass your own order, make sure its status matches.
 *
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            // Evaluated after the states, so it follows the chosen status.
            'order_id' => fn (array $attributes) => Order::factory()->status(
                $attributes['cancelled_at'] ?? null ? OrderStatus::Dibatalkan : $attributes['status']->orderStatus(),
            ),
            'vehicle_id' => Vehicle::factory(),
            'driver_id' => Driver::factory(),
            'scheduled_date' => now()->addDay()->toDateString(),
            'status' => ShipmentStatus::Dijadwalkan,
            'notes' => null,
            'scheduled_by' => User::factory()->admin(),
        ];
    }

    public function dijadwalkan(): static
    {
        return $this->state(['status' => ShipmentStatus::Dijadwalkan]);
    }

    public function dalamPengiriman(): static
    {
        return $this->state([
            'status' => ShipmentStatus::DalamPengiriman,
            'scheduled_date' => now()->toDateString(),
            'departed_at' => now(),
        ]);
    }

    public function selesai(): static
    {
        return $this->state([
            'status' => ShipmentStatus::Selesai,
            'scheduled_date' => now()->subDay()->toDateString(),
            'departed_at' => now()->subDay(),
            'delivered_at' => now(),
        ]);
    }

    /** Scheduled, then the order was cancelled before dispatch (R6). */
    public function cancelled(): static
    {
        return $this->state([
            'status' => ShipmentStatus::Dijadwalkan,
            'cancelled_at' => now(),
        ]);
    }
}
