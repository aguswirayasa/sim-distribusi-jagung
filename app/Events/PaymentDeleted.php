<?php

namespace App\Events;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The admin deleted the latest payment of an order (a correction). `payment`
 * is the deleted model; its attributes are still readable.
 */
class PaymentDeleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment, public readonly User $by) {}
}
