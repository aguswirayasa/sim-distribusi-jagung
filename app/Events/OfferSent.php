<?php

namespace App\Events;

use App\Models\PriceOffer;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The admin sent a price offer; the order is now Ditawarkan (BB-08). */
class OfferSent implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly PriceOffer $offer, public readonly User $by) {}
}
