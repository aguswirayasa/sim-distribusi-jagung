<?php

use App\Enums\OfferStatus;
use App\Enums\OrderStatus as S;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\ShipmentStatus;
use App\Enums\StockMovementType;

/*
 * The allowed order transitions, written out by hand from PLAN §4 so the
 * test does not just mirror the enum's own table.
 */
const ALLOWED_ORDER_TRANSITIONS = [
    'menunggu_penawaran' => ['ditawarkan', 'dibatalkan'],
    'ditawarkan' => ['disetujui', 'ditolak_pembeli', 'menunggu_penawaran', 'dibatalkan'],
    'ditolak_pembeli' => ['ditawarkan', 'dibatalkan'],
    'disetujui' => ['dijadwalkan', 'dibatalkan'],
    'dijadwalkan' => ['dalam_pengiriman', 'dibatalkan'],
    'dalam_pengiriman' => ['selesai'],
    'selesai' => [],
    'dibatalkan' => [],
];

dataset('order transitions', function () {
    foreach (S::cases() as $from) {
        foreach (S::cases() as $to) {
            $allowed = in_array($to->value, ALLOWED_ORDER_TRANSITIONS[$from->value], true);
            yield "{$from->value} → {$to->value}" => [$from, $to, $allowed];
        }
    }
});

it('allows exactly the order transitions in PLAN §4', function (S $from, S $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with('order transitions');

it('covers every order status in the transition table', function () {
    expect(array_keys(ALLOWED_ORDER_TRANSITIONS))->toEqualCanonicalizing(S::values());
});

it('never lets an order go back once it is allocated or shipped', function () {
    expect(S::Disetujui->canTransitionTo(S::Ditawarkan))->toBeFalse()
        ->and(S::Dijadwalkan->canTransitionTo(S::Disetujui))->toBeFalse()
        ->and(S::DalamPengiriman->canTransitionTo(S::Dibatalkan))->toBeFalse()
        ->and(S::Selesai->canTransitionTo(S::DalamPengiriman))->toBeFalse();
});

it('labels every status in Indonesian and gives it a DESIGN §2 chip', function () {
    $chips = ['chip-neutral', 'chip-success', 'chip-active', 'chip-attention', 'chip-danger'];

    foreach ([S::class, OfferStatus::class, ShipmentStatus::class, StockMovementType::class, PaymentStatus::class] as $enum) {
        foreach ($enum::cases() as $case) {
            expect($case->label())->toBeString()->not->toBeEmpty()
                ->and($case->chip())->toBeIn($chips);
        }
    }
});

it('uses the DESIGN §2 chips for order statuses', function () {
    expect(S::MenungguPenawaran->chip())->toBe('chip-neutral')
        ->and(S::Ditawarkan->chip())->toBe('chip-neutral')
        ->and(S::DitolakPembeli->chip())->toBe('chip-danger')
        ->and(S::Disetujui->chip())->toBe('chip-success')
        ->and(S::Dijadwalkan->chip())->toBe('chip-neutral')
        ->and(S::DalamPengiriman->chip())->toBe('chip-active')
        ->and(S::Selesai->chip())->toBe('chip-success')
        ->and(S::Dibatalkan->chip())->toBe('chip-danger');
});

it('shows Ditawarkan as attention to the buyer only', function () {
    expect(S::Ditawarkan->chipFor(Role::Pembeli))->toBe('chip-attention')
        ->and(S::Ditawarkan->chipFor(Role::Admin))->toBe('chip-neutral')
        ->and(S::Ditawarkan->labelFor(Role::Pembeli))->toBe('Perlu respons Anda')
        ->and(S::Ditawarkan->labelFor(Role::Admin))->toBe('Ditawarkan')
        ->and(S::Disetujui->chipFor(Role::Pembeli))->toBe(S::Disetujui->chip());
});

it('knows which statuses allocate stock (R1)', function () {
    expect(S::allocatedStatuses())->toBe([S::Disetujui, S::Dijadwalkan]);

    foreach (S::cases() as $status) {
        expect($status->isAllocated())->toBe(in_array($status, [S::Disetujui, S::Dijadwalkan], true));
    }
});

it('allows offers only while waiting for one or after a rejection (R2)', function () {
    $canOffer = array_values(array_filter(S::cases(), fn (S $s) => $s->canReceiveOffer()));

    expect($canOffer)->toBe([S::MenungguPenawaran, S::DitolakPembeli]);
});

it('lets the buyer cancel only before accepting and the admin only before dispatch', function () {
    $buyer = array_values(array_filter(S::cases(), fn (S $s) => $s->isCancellableByBuyer()));
    $admin = array_values(array_filter(S::cases(), fn (S $s) => $s->isCancellableByAdmin()));

    expect($buyer)->toBe([S::MenungguPenawaran, S::Ditawarkan, S::DitolakPembeli])
        ->and($admin)->toBe([S::MenungguPenawaran, S::Ditawarkan, S::DitolakPembeli, S::Disetujui, S::Dijadwalkan]);
});

it('marks only Selesai and Dibatalkan as final', function () {
    $final = array_values(array_filter(S::cases(), fn (S $s) => $s->isFinal()));

    expect($final)->toBe([S::Selesai, S::Dibatalkan]);
});

it('steps shipments forward one status at a time', function () {
    expect(ShipmentStatus::Dijadwalkan->next())->toBe(ShipmentStatus::DalamPengiriman)
        ->and(ShipmentStatus::DalamPengiriman->next())->toBe(ShipmentStatus::Selesai)
        ->and(ShipmentStatus::Selesai->next())->toBeNull();
});

dataset('shipment transitions', function () {
    $allowed = ['dijadwalkan' => 'dalam_pengiriman', 'dalam_pengiriman' => 'selesai'];

    foreach (ShipmentStatus::cases() as $from) {
        foreach (ShipmentStatus::cases() as $to) {
            yield "{$from->value} → {$to->value}" => [$from, $to, ($allowed[$from->value] ?? null) === $to->value];
        }
    }
});

it('BB-17 forbids skipping or going back a shipment status', function (ShipmentStatus $from, ShipmentStatus $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with('shipment transitions');

it('maps every shipment status to an order status the order may reach', function () {
    expect(ShipmentStatus::Dijadwalkan->orderStatus())->toBe(S::Dijadwalkan)
        ->and(ShipmentStatus::DalamPengiriman->orderStatus())->toBe(S::DalamPengiriman)
        ->and(ShipmentStatus::Selesai->orderStatus())->toBe(S::Selesai);

    foreach (ShipmentStatus::cases() as $status) {
        if ($next = $status->next()) {
            expect($status->orderStatus()->canTransitionTo($next->orderStatus()))->toBeTrue();
        }
    }
});

it('only treats a pending offer as open', function () {
    foreach (OfferStatus::cases() as $status) {
        expect($status->isOpen())->toBe($status === OfferStatus::Pending);
    }

    expect(OfferStatus::Pending->chipFor(Role::Pembeli))->toBe('chip-attention')
        ->and(OfferStatus::Pending->chipFor(Role::Admin))->toBe('chip-neutral');
});

it('signs stock movements so out reduces on-hand', function () {
    expect(StockMovementType::In->sign())->toBe(1)
        ->and(StockMovementType::Out->sign())->toBe(-1)
        ->and(StockMovementType::Adjustment->sign())->toBe(1);
});

it('derives the payment status from amounts', function (string $paid, string $total, PaymentStatus $expected) {
    expect(PaymentStatus::fromAmounts($paid, $total))->toBe($expected);
})->with([
    'nothing paid' => ['0.00', '1000000.00', PaymentStatus::BelumBayar],
    'part paid' => ['250000.00', '1000000.00', PaymentStatus::Sebagian],
    'one rupiah short' => ['999999.99', '1000000.00', PaymentStatus::Sebagian],
    'fully paid' => ['1000000.00', '1000000.00', PaymentStatus::Lunas],
]);
