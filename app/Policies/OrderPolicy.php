<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/**
 * Who may see and act on an order. Admins reach orders only through the
 * role:admin routes; a buyer only ever sees their own customer's orders.
 * Status rules (can it still be cancelled?) live in OrderWorkflow, which
 * refuses with a DomainRuleException the controller flashes.
 */
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->isAdmin() || $this->owns($user, $order);
    }

    /** B-09 for the buyer; A-04 for the admin. */
    public function cancel(User $user, Order $order): bool
    {
        return $user->isAdmin() || $this->owns($user, $order);
    }

    /** B-05: only the order's own buyer answers its price offer. */
    public function respond(User $user, Order $order): bool
    {
        return $this->owns($user, $order);
    }

    private function owns(User $user, Order $order): bool
    {
        $customerId = $user->isBuyer() ? $user->customer?->id : null;

        return $customerId !== null && $order->customer_id === $customerId;
    }
}
