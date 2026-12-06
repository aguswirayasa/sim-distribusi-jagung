<?php

namespace App\Notifications;

use App\Models\PriceOffer;

/** To admins: the buyer rejected; a new offer can be sent (BB-11). */
class OfferRejected extends OrderNotification
{
    public function __construct(public readonly PriceOffer $offer)
    {
        parent::__construct($offer->order);
    }

    protected function title(): string
    {
        return "Penawaran {$this->order->code} ditolak";
    }

    protected function body(): string
    {
        $reason = $this->offer->reject_reason ? " Alasan: {$this->offer->reject_reason}" : ' Tanpa alasan.';

        return sprintf('%s menolak %s/kg.%s', $this->order->customer->displayName(), rupiah($this->offer->price_per_kg), $reason);
    }

    protected function icon(): string
    {
        return 'circle-x';
    }
}
