<?php

namespace App\Notifications;

/** To admins: a buyer placed an order that needs an offer. */
class OrderSubmitted extends OrderNotification
{
    protected function title(): string
    {
        return "Pesanan baru {$this->order->code}";
    }

    protected function body(): string
    {
        return sprintf('%s memesan %s ke %s. Kirim penawaran harga.', $this->order->customer->displayName(), kg($this->order->qty_kg), $this->order->destination_regency);
    }

    protected function icon(): string
    {
        return 'clipboard-plus';
    }
}
