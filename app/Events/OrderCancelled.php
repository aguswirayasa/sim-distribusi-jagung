<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The order is Dibatalkan, by the buyer (B-09) or the admin (A-04, R6). */
class OrderCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly User $by,
        public readonly bool $byBuyer,
    ) {}
}
