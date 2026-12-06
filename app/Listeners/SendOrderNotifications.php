<?php

namespace App\Listeners;

use App\Enums\Role;
use App\Events\OfferAcceptBlocked;
use App\Events\OfferAccepted;
use App\Events\OfferRejected;
use App\Events\OfferSent;
use App\Events\OrderCancelled;
use App\Events\OrderSubmitted;
use App\Models\Order;
use App\Models\User;
use App\Notifications;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Turns order events into in-app notifications (B-08). Laravel discovers
 * every public handle*() method here by its event type hint, so no
 * provider registration is needed.
 *
 * Pattern for M4 (T4.3 shipments, T4.6 payments): add a sibling class such
 * as ShipmentNotifications with handle*() methods, send to buyerOf() or
 * admins(), and never notify the user who caused the event.
 */
class SendOrderNotifications
{
    public function handleOrderSubmitted(OrderSubmitted $event): void
    {
        $this->send(self::admins(), new Notifications\OrderSubmitted($event->order), $event->by);
    }

    public function handleOfferSent(OfferSent $event): void
    {
        $this->send(self::buyerOf($event->offer->order), new Notifications\OfferSent($event->offer), $event->by);
    }

    public function handleOfferAccepted(OfferAccepted $event): void
    {
        $this->send(self::admins(), new Notifications\OfferAccepted($event->offer), $event->by);
    }

    public function handleOfferRejected(OfferRejected $event): void
    {
        $this->send(self::admins(), new Notifications\OfferRejected($event->offer), $event->by);
    }

    /**
     * A buyer may retry an accept several times while stock is short. Each
     * admin gets one "Stok kurang" per offer until they read it; a failure
     * after that notifies them again.
     */
    public function handleOfferAcceptBlocked(OfferAcceptBlocked $event): void
    {
        $offerId = $event->offer->id;

        $admins = self::admins()->reject(fn (User $admin) => $admin->unreadNotifications()
            ->where('type', Notifications\OfferAcceptBlocked::class)
            ->get()
            ->contains(fn ($notification) => ($notification->data['offer_id'] ?? null) === $offerId));

        $this->send($admins, new Notifications\OfferAcceptBlocked($event->offer, $event->reason), $event->by);
    }

    public function handleOrderCancelled(OrderCancelled $event): void
    {
        $recipients = $event->byBuyer ? self::admins() : self::buyerOf($event->order);

        $this->send($recipients, new Notifications\OrderCancelled($event->order, $event->byBuyer), $event->by);
    }

    /** @return Collection<int, User> */
    public static function admins(): Collection
    {
        return User::where('role', Role::Admin)->get();
    }

    /**
     * The order's buyer account; none for an admin-created customer.
     *
     * @return Collection<int, User>
     */
    public static function buyerOf(Order $order): Collection
    {
        return collect([$order->customer?->user])->filter()->values();
    }

    /** @param  Collection<int, User>  $recipients */
    private function send(Collection $recipients, BaseNotification $notification, ?User $actor): void
    {
        $recipients = $recipients->reject(fn (User $user) => $actor !== null && $user->is($actor));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $notification);
        }
    }
}
