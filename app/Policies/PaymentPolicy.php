<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/**
 * Proof images are private (local disk). An admin may open any; a buyer only
 * the ones on their own customer's orders.
 */
class PaymentPolicy
{
    public function viewProof(User $user, Payment $payment): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $customerId = $user->isBuyer() ? $user->customer?->id : null;

        return $customerId !== null && $payment->order()->value('customer_id') === $customerId;
    }
}
