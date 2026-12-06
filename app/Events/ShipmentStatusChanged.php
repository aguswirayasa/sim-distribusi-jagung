<?php

namespace App\Events;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A shipment entered a status: Dijadwalkan when it is scheduled (`from` is
 * null), then Dalam pengiriman and Selesai. ShipmentService fires it for
 * every row it writes to shipment_status_logs. The buyer is notified (B-08).
 */
class ShipmentStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Shipment $shipment,
        public readonly ?ShipmentStatus $from,
        public readonly ShipmentStatus $to,
        public readonly User $by,
    ) {}
}
