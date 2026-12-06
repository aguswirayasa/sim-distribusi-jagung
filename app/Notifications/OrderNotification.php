<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Base for in-app (database) notifications about one order (B-08). No mail.
 *
 * Stored data: title, body, icon, order_id, order_code and `route`, the
 * route name of the order page for the recipient's role (resolved when the
 * notification is opened, so stored rows survive a change of APP_URL).
 * M4 notifications (shipment status, payment recorded) extend this class.
 */
abstract class OrderNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Order $order) {}

    abstract protected function title(): string;

    abstract protected function body(): string;

    protected function icon(): string
    {
        return 'clipboard-list';
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            'icon' => $this->icon(),
            'order_id' => $this->order->id,
            'order_code' => $this->order->code,
            'route' => $notifiable->isAdmin() ? 'admin.orders.show' : 'buyer.orders.show',
        ];
    }
}
