<?php

namespace App\Support\Navigation;

use App\Enums\OrderStatus;
use App\Models\Order;

/**
 * Sidebar badge for the admin "Pesanan" item (config/navigation.php):
 * orders that can receive an offer now, i.e. Menunggu penawaran or
 * Ditolak pembeli (R2).
 */
class OrdersAwaitingOffer
{
    public function __invoke(): ?int
    {
        return Order::inStatus(self::statuses())->count() ?: null;
    }

    /** @return list<OrderStatus> */
    public static function statuses(): array
    {
        return array_values(array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->canReceiveOffer()));
    }
}
