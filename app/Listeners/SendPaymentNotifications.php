<?php

namespace App\Listeners;

use App\Events\PaymentDeleted;
use App\Events\PaymentRecorded;
use App\Models\Payment;
use App\Models\User;
use App\Notifications;
use Illuminate\Support\Facades\Notification;

/**
 * Payment notifications (B-08): the order's buyer hears when a transfer is
 * recorded or a record is removed. Never the actor, as in
 * SendOrderNotifications. Discovered by its handle*() type hints.
 */
class SendPaymentNotifications
{
    public function handlePaymentRecorded(PaymentRecorded $event): void
    {
        $this->sendToBuyer(new Notifications\PaymentRecorded($this->fresh($event->payment)), $event);
    }

    public function handlePaymentDeleted(PaymentDeleted $event): void
    {
        $this->sendToBuyer(new Notifications\PaymentDeleted($this->fresh($event->payment)), $event);
    }

    private function fresh(Payment $payment): Payment
    {
        // The order was loaded under the lock; read it again after commit for the current balance.
        return $payment->setRelation('order', $payment->order()->with('customer.user')->firstOrFail());
    }

    private function sendToBuyer(Notifications\OrderNotification $notification, PaymentRecorded|PaymentDeleted $event): void
    {
        $recipients = SendOrderNotifications::buyerOf($notification->order)
            ->reject(fn (User $user) => $user->is($event->by));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $notification);
        }
    }
}
