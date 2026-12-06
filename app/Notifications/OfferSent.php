<?php

namespace App\Notifications;

use App\Models\PriceOffer;

/** To the buyer: a price offer is waiting for their answer (BB-08). */
class OfferSent extends OrderNotification
{
    public function __construct(public readonly PriceOffer $offer)
    {
        parent::__construct($offer->order);
    }

    protected function title(): string
    {
        return "Penawaran harga untuk {$this->order->code}";
    }

    protected function body(): string
    {
        return sprintf('%s/kg, total %s. Berlaku hingga %s. Setujui atau tolak penawaran ini.', rupiah($this->offer->price_per_kg), rupiah($this->offer->total_amount), tanggal($this->offer->valid_until));
    }

    protected function icon(): string
    {
        return 'hand-coins';
    }
}
