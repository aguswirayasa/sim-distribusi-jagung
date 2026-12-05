<?php

namespace App\Enums;

/** Status of one price offer. An order has at most one Pending offer (R2). */
enum OfferStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Superseded = 'superseded';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu respons',
            self::Accepted => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Superseded => 'Digantikan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    public function chip(): string
    {
        return match ($this) {
            self::Pending, self::Superseded, self::Expired => 'chip-neutral',
            self::Accepted => 'chip-success',
            self::Rejected => 'chip-danger',
        };
    }

    /** Buyers see their open offer as needing attention, like OrderStatus::Ditawarkan. */
    public function chipFor(Role $role): string
    {
        return $this === self::Pending && $role === Role::Pembeli ? 'chip-attention' : $this->chip();
    }

    /** Only an open offer can be answered, superseded or expire. */
    public function isOpen(): bool
    {
        return $this === self::Pending;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
