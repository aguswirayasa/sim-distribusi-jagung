<?php

namespace App\Listeners;

use App\Events\ShipmentRescheduled;
use App\Events\ShipmentStatusChanged;
use App\Models\User;
use App\Notifications;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Delivery notifications (B-06, B-08): the order's buyer hears about every
 * shipment status and every reschedule. Only admins change a shipment, so
 * the buyer is never the actor; the actor is skipped anyway, as in
 * SendOrderNotifications. Discovered by its handle*() type hints.
 */
class SendShipmentNotifications
{
    public function handleShipmentStatusChanged(ShipmentStatusChanged $event): void
    {
        $shipment = $event->shipment->loadMissing(['order.customer.user', 'vehicle', 'driver']);

        $this->send(
            SendOrderNotifications::buyerOf($shipment->order),
            new Notifications\ShipmentStatusChanged($shipment, $event->to),
            $event->by,
        );
    }

    public function handleShipmentRescheduled(ShipmentRescheduled $event): void
    {
        $shipment = $event->shipment->loadMissing(['order.customer.user', 'vehicle', 'driver']);

        $this->send(SendOrderNotifications::buyerOf($shipment->order), new Notifications\ShipmentRescheduled($shipment), $event->by);
    }

    /** @param  Collection<int, User>  $recipients */
    private function send(Collection $recipients, Notifications\OrderNotification $notification, User $actor): void
    {
        $recipients = $recipients->reject(fn (User $user) => $user->is($actor));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $notification);
        }
    }
}
