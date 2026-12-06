<?php

namespace App\Events;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Every order status change made by OrderWorkflow, including the ones
 * ShipmentService makes through markScheduled() / markDispatched() /
 * markCompleted(). Listen to this for audit logs (A-14); listen to the
 * specific events above for notifications.
 */
class OrderStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
    ) {}
}
