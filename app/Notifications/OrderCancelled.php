<?php

namespace App\Notifications;

use App\Models\Order;

/** To the other side: admins when the buyer cancels, the buyer when the admin does. */
class OrderCancelled extends OrderNotification
{
    public function __construct(Order $order, public readonly bool $byBuyer)
    {
        parent::__construct($order);
    }

    protected function title(): string
    {
        return "Pesanan {$this->order->code} dibatalkan";
    }

    protected function body(): string
    {
        $who = $this->byBuyer ? $this->order->customer->displayName().' membatalkan pesanan' : 'Admin membatalkan pesanan Anda';
        $reason = $this->order->cancel_reason ? " Alasan: {$this->order->cancel_reason}" : '';

        return "{$who}.{$reason}";
    }

    protected function icon(): string
    {
        return 'ban';
    }
}
