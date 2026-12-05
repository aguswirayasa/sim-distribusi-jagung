<?php

namespace App\Services;

use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

/**
 * Vehicles (A-06). A vehicle that has ever been on a shipment is kept for
 * history (shipments.vehicle_id is restrictOnDelete): "deleting" it only
 * deactivates it, so it is no longer offered when scheduling.
 */
class VehicleService
{
    /** @param  array<string, mixed>  $data */
    public function create(array $data): Vehicle
    {
        return DB::transaction(fn () => Vehicle::create($data));
    }

    /** @param  array<string, mixed>  $data */
    public function update(Vehicle $vehicle, array $data): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $data) {
            $vehicle->update($data);

            return $vehicle;
        });
    }

    /** Delete, or deactivate when it has shipments. Returns true when the row was deleted. */
    public function delete(Vehicle $vehicle): bool
    {
        return DB::transaction(function () use ($vehicle) {
            $vehicle = Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();

            if ($vehicle->shipments()->exists()) {
                $vehicle->update(['is_active' => false]);

                return false;
            }

            $vehicle->delete();

            return true;
        });
    }

    public function isDeletable(Vehicle $vehicle): bool
    {
        return ! $vehicle->shipments()->exists();
    }
}
