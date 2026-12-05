<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Raw ledger rows for tests that need a ledger without going through
 * StockService. Application code must use StockService.
 *
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => StockMovementType::In,
            'qty_kg' => (string) (fake()->numberBetween(10, 40) * 1000).'.00',
            'moved_at' => now()->toDateString(),
            'source_note' => 'Beli dari petani',
            'shipment_id' => null,
            'recorded_by' => User::factory()->admin(),
        ];
    }

    public function in(int|string $kg): static
    {
        return $this->state(['type' => StockMovementType::In, 'qty_kg' => $kg]);
    }

    /** Signed: negative removes stock. */
    public function adjustment(int|string $signedKg): static
    {
        return $this->state(['type' => StockMovementType::Adjustment, 'qty_kg' => $signedKg, 'source_note' => 'Penyesuaian']);
    }

    /** The stock-out row for a dispatched shipment, with the order's qty. */
    public function outFor(Shipment $shipment): static
    {
        return $this->state([
            'type' => StockMovementType::Out,
            'qty_kg' => $shipment->order->qty_kg,
            'shipment_id' => $shipment->id,
            'source_note' => "Pengiriman {$shipment->code}",
        ]);
    }
}
