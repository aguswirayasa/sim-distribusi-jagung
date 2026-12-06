<?php

namespace App\Events;

use App\Models\Shipment;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A scheduled shipment was replaced before departure (other vehicle, driver
 * or date). `previous` is now cancelled; `shipment` is the new row, still
 * Dijadwalkan. The order status does not change.
 */
class ShipmentRescheduled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Shipment $previous,
        public readonly Shipment $shipment,
        public readonly User $by,
    ) {}
}
