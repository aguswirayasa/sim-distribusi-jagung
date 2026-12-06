<?php

namespace App\Events;

use App\Models\PriceOffer;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The buyer rejected an offer; the order is Ditolak pembeli and can get a new offer (BB-11). */
class OfferRejected implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly PriceOffer $offer, public readonly User $by) {}
}
