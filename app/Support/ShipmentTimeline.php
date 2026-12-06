<?php

namespace App\Support;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;

/**
 * Steps for <x-timeline> (DESIGN §5): Dijadwalkan → Dalam pengiriman →
 * Selesai, each with the time it happened. Used by the admin shipment page
 * and the buyer's order page, so both draw a delivery the same way.
 */
class ShipmentTimeline
{
    /** @return list<array{label: string, time: ?string, meta?: string, state: string}> */
    public static function steps(Shipment $shipment): array
    {
        $current = $shipment->status;
        $scheduledAt = $shipment->relationLoaded('statusLogs')
            ? $shipment->statusLogs->firstWhere('status', ShipmentStatus::Dijadwalkan)?->changed_at
            : null;

        $steps = [];
        foreach (ShipmentStatus::cases() as $i => $status) {
            $position = $i <=> array_search($current, ShipmentStatus::cases(), true);

            $step = [
                'label' => $status->label(),
                'time' => match ($status) {
                    ShipmentStatus::Dijadwalkan => waktu($scheduledAt ?? $shipment->created_at),
                    ShipmentStatus::DalamPengiriman => $shipment->departed_at ? waktu($shipment->departed_at) : null,
                    ShipmentStatus::Selesai => $shipment->delivered_at ? waktu($shipment->delivered_at) : null,
                },
                'state' => match (true) {
                    $position < 0, $current === ShipmentStatus::Selesai => 'done',
                    $position === 0 => 'current',
                    default => 'upcoming',
                },
            ];

            $meta = match ($status) {
                ShipmentStatus::Dijadwalkan => 'kirim '.tanggal($shipment->scheduled_date),
                ShipmentStatus::DalamPengiriman => $shipment->departed_at ? $shipment->vehicle?->plate_number : null,
                ShipmentStatus::Selesai => null,
            };

            if ($meta !== null) {
                $step['meta'] = $meta;
            }

            $steps[] = $step;
        }

        return $steps;
    }
}
