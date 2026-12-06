<?php

namespace App\Events;

use App\Models\PriceOffer;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** An open offer passed `valid_until`; its order is back to Menunggu penawaran (Q4). */
class OfferExpired implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly PriceOffer $offer) {}
}
