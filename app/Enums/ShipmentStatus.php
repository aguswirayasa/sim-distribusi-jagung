<?php

namespace App\Enums;

/** Exactly three delivery statuses (proposal rule 8). Only forward, one step at a time (R6). */
enum ShipmentStatus: string
{
    case Dijadwalkan = 'dijadwalkan';
    case DalamPengiriman = 'dalam_pengiriman';
    case Selesai = 'selesai';

    public function label(): string
    {
        return match ($this) {
            self::Dijadwalkan => 'Dijadwalkan',
            self::DalamPengiriman => 'Dalam pengiriman',
            self::Selesai => 'Selesai',
        };
    }

    public function chip(): string
    {
        return match ($this) {
            self::Dijadwalkan => 'chip-neutral',
            self::DalamPengiriman => 'chip-active',
            self::Selesai => 'chip-success',
        };
    }

    /** The next status, or null when the delivery is finished. */
    public function next(): ?self
    {
        return match ($this) {
            self::Dijadwalkan => self::DalamPengiriman,
            self::DalamPengiriman => self::Selesai,
            self::Selesai => null,
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return $this->next() === $to;
    }

    /** The order status that goes with this shipment status. */
    public function orderStatus(): OrderStatus
    {
        return match ($this) {
            self::Dijadwalkan => OrderStatus::Dijadwalkan,
            self::DalamPengiriman => OrderStatus::DalamPengiriman,
            self::Selesai => OrderStatus::Selesai,
        };
    }

    /** Vehicle and driver are busy (R4). */
    public function isUnfinished(): bool
    {
        return $this !== self::Selesai;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
