<?php

namespace App\Enums;

/** Computed from the payments of an order, never stored (R7). */
enum PaymentStatus: string
{
    case BelumBayar = 'belum_bayar';
    case Sebagian = 'sebagian';
    case Lunas = 'lunas';

    public function label(): string
    {
        return match ($this) {
            self::BelumBayar => 'Belum bayar',
            self::Sebagian => 'Sebagian',
            self::Lunas => 'Lunas',
        };
    }

    public function chip(): string
    {
        return match ($this) {
            self::BelumBayar => 'chip-attention',
            self::Sebagian => 'chip-neutral',
            self::Lunas => 'chip-success',
        };
    }

    /**
     * Derive the status from what has been paid against the order total.
     * Amounts are decimal strings in rupiah; compared with bcmath.
     */
    public static function fromAmounts(string|int $paid, string|int $total): self
    {
        $paid = (string) $paid;
        $total = (string) $total;

        if (bccomp($paid, '0', 2) <= 0) {
            return self::BelumBayar;
        }

        return bccomp($paid, $total, 2) >= 0 ? self::Lunas : self::Sebagian;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
