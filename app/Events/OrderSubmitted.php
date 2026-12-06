<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A new order is waiting for an offer (B-03). Fired by OrderWorkflow::submit(). */
class OrderSubmitted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Order $order, public readonly User $by) {}
}
