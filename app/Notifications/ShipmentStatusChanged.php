<?php

namespace App\Notifications;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;

/** To the buyer: their delivery was scheduled, left, or arrived (B-06, B-08). */
class ShipmentStatusChanged extends OrderNotification
{
    public function __construct(public readonly Shipment $shipment, public readonly ShipmentStatus $status)
    {
        parent::__construct($shipment->order);
    }

    protected function title(): string
    {
        return match ($this->status) {
            ShipmentStatus::Dijadwalkan => "Pesanan {$this->order->code} dijadwalkan dikirim",
            ShipmentStatus::DalamPengiriman => "Pesanan {$this->order->code} sedang dikirim",
            ShipmentStatus::Selesai => "Pesanan {$this->order->code} sudah diterima",
        };
    }

    protected function body(): string
    {
        $s = $this->shipment;

        return match ($this->status) {
            ShipmentStatus::Dijadwalkan => sprintf('Pengiriman %s dijadwalkan %s dengan %s (%s).', $s->code, tanggal($s->scheduled_date), $s->vehicle->plate_number, $s->driver->name),
            ShipmentStatus::DalamPengiriman => sprintf('%s berangkat %s dengan %s. Pengemudi: %s, %s.', $s->code, waktu($s->departed_at), $s->vehicle->plate_number, $s->driver->name, $s->driver->phone),
            ShipmentStatus::Selesai => sprintf('%s selesai %s. Terima kasih.', $s->code, waktu($s->delivered_at)),
        };
    }

    protected function icon(): string
    {
        return $this->status === ShipmentStatus::Selesai ? 'package-check' : 'truck';
    }
}
