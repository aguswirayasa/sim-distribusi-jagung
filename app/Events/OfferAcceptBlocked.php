<?php

namespace App\Events;

use App\Exceptions\InsufficientStockException;
use App\Models\PriceOffer;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * R3: the buyer tried to accept, but available stock no longer covers the
 * order. Nothing changed (BB-10); the admin is told so they can act.
 * Fired after the accept transaction rolled back, so it is not deferred.
 */
class OfferAcceptBlocked
{
    use Dispatchable;

    public function __construct(
        public readonly PriceOffer $offer,
        public readonly User $by,
        public readonly InsufficientStockException $reason,
    ) {}
}
