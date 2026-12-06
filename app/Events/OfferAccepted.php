<?php

namespace App\Events;

use App\Models\PriceOffer;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The buyer accepted an offer; the order is Disetujui and its qty is allocated (BB-09). */
class OfferAccepted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly PriceOffer $offer, public readonly User $by) {}
}
