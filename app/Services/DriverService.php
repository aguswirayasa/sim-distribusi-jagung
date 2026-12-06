<?php

namespace App\Services;

use App\Models\Driver;
use Illuminate\Support\Facades\DB;

/**
 * Drivers (A-07). Same rule as vehicles: a driver who has been on a
 * shipment is kept for history and only deactivated.
 */
class DriverService
{
    /** @param  array<string, mixed>  $data */
    public function create(array $data): Driver
    {
        return DB::transaction(fn () => Driver::create($data));
    }

    /** @param  array<string, mixed>  $data */
    public function update(Driver $driver, array $data): Driver
    {
        return DB::transaction(function () use ($driver, $data) {
            $driver->update($data);

            return $driver;
        });
    }

    /** Delete, or deactivate when the driver has shipments. Returns true when the row was deleted. */
    public function delete(Driver $driver): bool
    {
        return DB::transaction(function () use ($driver) {
            $driver = Driver::whereKey($driver->getKey())->lockForUpdate()->firstOrFail();

            if ($driver->shipments()->exists()) {
                $driver->update(['is_active' => false]);

                return false;
            }

            $driver->delete();

            return true;
        });
    }

    public function isDeletable(Driver $driver): bool
    {
        return ! $driver->shipments()->exists();
    }
}
