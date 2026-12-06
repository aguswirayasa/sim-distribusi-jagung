<?php

namespace App\Notifications;

use App\Models\PriceOffer;

/** To admins: the buyer accepted; the order is ready to schedule (BB-09). */
class OfferAccepted extends OrderNotification
{
    public function __construct(public readonly PriceOffer $offer)
    {
        parent::__construct($offer->order);
    }

    protected function title(): string
    {
        return "Penawaran {$this->order->code} disetujui";
    }

    protected function body(): string
    {
        return sprintf('%s menyetujui %s/kg, total %s. Jadwalkan pengirimannya.', $this->order->customer->displayName(), rupiah($this->offer->price_per_kg), rupiah($this->offer->total_amount));
    }

    protected function icon(): string
    {
        return 'circle-check';
    }
}
