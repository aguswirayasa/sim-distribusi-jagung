<?php

namespace Database\Factories;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShipmentStatusLog>
 */
class ShipmentStatusLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'shipment_id' => Shipment::factory(),
            'status' => ShipmentStatus::Dijadwalkan,
            'changed_by' => User::factory()->admin(),
            'changed_at' => now(),
            'note' => null,
        ];
    }

    public function status(ShipmentStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
