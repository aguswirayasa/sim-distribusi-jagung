<?php

namespace App\Enums;

/**
 * A row in the stock ledger. `In` and `Out` store a positive qty_kg;
 * `Adjustment` stores a signed qty_kg (PLAN §6).
 */
enum StockMovementType: string
{
    case In = 'in';
    case Out = 'out';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::In => 'Stok masuk',
            self::Out => 'Stok keluar',
            self::Adjustment => 'Penyesuaian',
        };
    }

    public function chip(): string
    {
        return match ($this) {
            self::In => 'chip-success',
            self::Out, self::Adjustment => 'chip-neutral',
        };
    }

    /** Multiplier applied to qty_kg when summing on-hand stock. */
    public function sign(): int
    {
        return $this === self::Out ? -1 : 1;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
