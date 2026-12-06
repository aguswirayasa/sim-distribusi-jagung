<?php

namespace App\Notifications;

use App\Exceptions\InsufficientStockException;
use App\Models\PriceOffer;

/**
 * To admins (R3): the buyer tried to accept, but stock was short (BB-10).
 * An admin who still has an unread one for the same offer is not sent
 * another (see SendOrderNotifications::handleOfferAcceptBlocked()).
 */
class OfferAcceptBlocked extends OrderNotification
{
    public function __construct(public readonly PriceOffer $offer, public readonly InsufficientStockException $reason)
    {
        parent::__construct($offer->order);
    }

    /** Also stores offer_id, so a repeat for the same offer can be skipped while this one is unread. */
    public function toArray(object $notifiable): array
    {
        return parent::toArray($notifiable) + ['offer_id' => $this->offer->id];
    }

    protected function title(): string
    {
        return "Stok kurang untuk {$this->order->code}";
    }

    protected function body(): string
    {
        return sprintf('%s ingin menyetujui penawaran, tetapi stok tersedia %s dari %s yang dibutuhkan. Tambah stok atau hubungi pembeli.', $this->order->customer->displayName(), kg($this->reason->availableKg), kg($this->reason->requestedKg));
    }

    protected function icon(): string
    {
        return 'triangle-alert';
    }
}
