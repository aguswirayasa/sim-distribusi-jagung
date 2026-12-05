<?php

namespace App\Enums;

/**
 * Life cycle of an order (PLAN §4). Transitions are only ever made by
 * OrderWorkflow / ShipmentService; this enum only says which are legal.
 */
enum OrderStatus: string
{
    case MenungguPenawaran = 'menunggu_penawaran';
    case Ditawarkan = 'ditawarkan';
    case DitolakPembeli = 'ditolak_pembeli';
    case Disetujui = 'disetujui';
    case Dijadwalkan = 'dijadwalkan';
    case DalamPengiriman = 'dalam_pengiriman';
    case Selesai = 'selesai';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::MenungguPenawaran => 'Menunggu penawaran',
            self::Ditawarkan => 'Ditawarkan',
            self::DitolakPembeli => 'Ditolak pembeli',
            self::Disetujui => 'Disetujui',
            self::Dijadwalkan => 'Dijadwalkan',
            self::DalamPengiriman => 'Dalam pengiriman',
            self::Selesai => 'Selesai',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    /** Label as a given role should read it: buyers see "Perlu respons Anda" for an open offer. */
    public function labelFor(Role $role): string
    {
        return $this === self::Ditawarkan && $role === Role::Pembeli
            ? 'Perlu respons Anda'
            : $this->label();
    }

    /** Chip class (DESIGN §2), as the admin sees it. */
    public function chip(): string
    {
        return match ($this) {
            self::MenungguPenawaran, self::Ditawarkan, self::Dijadwalkan => 'chip-neutral',
            self::Disetujui, self::Selesai => 'chip-success',
            self::DalamPengiriman => 'chip-active',
            self::DitolakPembeli, self::Dibatalkan => 'chip-danger',
        };
    }

    /** Chip class for a role: an open offer needs the buyer's attention. */
    public function chipFor(Role $role): string
    {
        return $this === self::Ditawarkan && $role === Role::Pembeli
            ? 'chip-attention'
            : $this->chip();
    }

    /**
     * Statuses this one may move to (PLAN §4).
     *
     * Two edges are not drawn in the PLAN §4 diagram but are required by
     * other parts of the plan:
     *  - Ditawarkan → MenungguPenawaran: the offer expired (Q4, T3.6), so the
     *    admin can send a new one.
     *  - Ditawarkan → Dibatalkan: the buyer cancels before accepting (B-09).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::MenungguPenawaran => [self::Ditawarkan, self::Dibatalkan],
            self::Ditawarkan => [self::Disetujui, self::DitolakPembeli, self::MenungguPenawaran, self::Dibatalkan],
            self::DitolakPembeli => [self::Ditawarkan, self::Dibatalkan],
            self::Disetujui => [self::Dijadwalkan, self::Dibatalkan],
            self::Dijadwalkan => [self::DalamPengiriman, self::Dibatalkan],
            self::DalamPengiriman => [self::Selesai],
            self::Selesai, self::Dibatalkan => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** R2: an admin may send a (new) price offer only from these statuses. */
    public function canReceiveOffer(): bool
    {
        return $this === self::MenungguPenawaran || $this === self::DitolakPembeli;
    }

    /** B-09: the buyer may cancel until they accept an offer. */
    public function isCancellableByBuyer(): bool
    {
        return in_array($this, [self::MenungguPenawaran, self::Ditawarkan, self::DitolakPembeli], true);
    }

    /** R6: the admin may cancel any order that has not been dispatched yet. */
    public function isCancellableByAdmin(): bool
    {
        return $this->canTransitionTo(self::Dibatalkan);
    }

    /** R1: the order's qty is held back from available stock. */
    public function isAllocated(): bool
    {
        return in_array($this, self::allocatedStatuses(), true);
    }

    /** The order has a deal price (agreed_price_per_kg / total_amount are set). */
    public function hasDealPrice(): bool
    {
        return in_array($this, [self::Disetujui, self::Dijadwalkan, self::DalamPengiriman, self::Selesai], true);
    }

    public function isFinal(): bool
    {
        return $this === self::Selesai || $this === self::Dibatalkan;
    }

    /**
     * R1: accepted but not yet shipped.
     *
     * @return list<self>
     */
    public static function allocatedStatuses(): array
    {
        return [self::Disetujui, self::Dijadwalkan];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
