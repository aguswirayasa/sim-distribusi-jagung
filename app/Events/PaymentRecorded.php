<?php

namespace App\Events;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** The admin recorded a bank transfer against an order (A-09, R7). The buyer is notified. */
class PaymentRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment, public readonly User $by) {}
}
