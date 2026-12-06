<?php

namespace App\Notifications;

use App\Models\Shipment;

/** To the buyer: the delivery has a new vehicle, driver or date. */
class ShipmentRescheduled extends OrderNotification
{
    public function __construct(public readonly Shipment $shipment)
    {
        parent::__construct($shipment->order);
    }

    protected function title(): string
    {
        return "Jadwal pengiriman {$this->order->code} diubah";
    }

    protected function body(): string
    {
        $s = $this->shipment;

        return sprintf('Sekarang %s, dikirim %s dengan %s (%s).', $s->code, tanggal($s->scheduled_date), $s->vehicle->plate_number, $s->driver->name);
    }

    protected function icon(): string
    {
        return 'calendar-sync';
    }
}
