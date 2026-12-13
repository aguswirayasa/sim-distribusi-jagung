<?php

namespace App\Listeners;

use App\Enums\ShipmentStatus;
use App\Events\OfferAccepted;
use App\Events\OfferExpired;
use App\Events\OfferRejected;
use App\Events\OfferSent;
use App\Events\OrderCancelled;
use App\Events\OrderSubmitted;
use App\Events\PaymentDeleted;
use App\Events\PaymentRecorded;
use App\Events\ShipmentRescheduled;
use App\Events\ShipmentStatusChanged;
use App\Events\StockAdjusted;
use App\Events\StockRecorded;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A-14 activity log: one entry per service-layer action, written from the
 * domain events (all dispatched after commit), so the services stay
 * untouched. The subject is the order, so an order's history can be
 * filtered, except for stock in and adjustments (log `persediaan`), whose
 * subject is the stock movement. The actor is the causer (null for the
 * hourly expiry job).
 * Discovered by its handle*() type hints, like the notification listeners.
 */
class LogActivity
{
    public const ORDERS = 'pesanan';

    public const SHIPMENTS = 'pengiriman';

    public const PAYMENTS = 'pembayaran';

    public const STOCK = 'persediaan';

    /** log_name => label, for the filter and the chips. */
    public const CATEGORIES = [
        self::ORDERS => 'Pesanan',
        self::SHIPMENTS => 'Pengiriman',
        self::PAYMENTS => 'Pembayaran',
        self::STOCK => 'Persediaan',
    ];

    public function handleOrderSubmitted(OrderSubmitted $e): void
    {
        $this->log(self::ORDERS, 'order.submitted', $e->order, $e->by, "Pesanan {$e->order->code} dibuat: ".kg($e->order->qty_kg).'.');
    }

    public function handleOfferSent(OfferSent $e): void
    {
        $offer = $e->offer;
        $this->log(self::ORDERS, 'offer.sent', $offer->order, $e->by, sprintf(
            'Penawaran %s/kg dikirim untuk %s, total %s, berlaku hingga %s.',
            rupiah($offer->price_per_kg), $offer->order->code, rupiah($offer->total_amount), tanggal($offer->valid_until),
        ), ['offer_id' => $offer->id, 'price_per_kg' => (string) $offer->price_per_kg]);
    }

    public function handleOfferAccepted(OfferAccepted $e): void
    {
        $this->log(self::ORDERS, 'offer.accepted', $e->offer->order, $e->by, "Penawaran untuk {$e->offer->order->code} disetujui ({$this->total($e->offer->order)}).", ['offer_id' => $e->offer->id]);
    }

    public function handleOfferRejected(OfferRejected $e): void
    {
        $reason = $e->offer->reject_reason ? " Alasan: {$e->offer->reject_reason}" : '';
        $this->log(self::ORDERS, 'offer.rejected', $e->offer->order, $e->by, "Penawaran untuk {$e->offer->order->code} ditolak.{$reason}", ['offer_id' => $e->offer->id]);
    }

    public function handleOfferExpired(OfferExpired $e): void
    {
        $this->log(self::ORDERS, 'offer.expired', $e->offer->order, null, "Penawaran untuk {$e->offer->order->code} kedaluwarsa.", ['offer_id' => $e->offer->id]);
    }

    public function handleOrderCancelled(OrderCancelled $e): void
    {
        $who = $e->byBuyer ? 'oleh pembeli' : 'oleh admin';
        $this->log(self::ORDERS, 'order.cancelled', $e->order, $e->by, "Pesanan {$e->order->code} dibatalkan {$who}.");
    }

    public function handleShipmentStatusChanged(ShipmentStatusChanged $e): void
    {
        $s = $e->shipment;
        $order = $s->order;

        [$event, $text] = match ($e->to) {
            ShipmentStatus::Dijadwalkan => ['shipment.scheduled', "Pengiriman {$s->code} untuk {$order->code} dijadwalkan ".tanggal($s->scheduled_date).'.'],
            ShipmentStatus::DalamPengiriman => ['shipment.dispatched', "Pengiriman {$s->code} berangkat; stok keluar ".kg($order->qty_kg).'.'],
            ShipmentStatus::Selesai => ['shipment.completed', "Pengiriman {$s->code} diterima; pesanan {$order->code} selesai."],
        };

        $this->log(self::SHIPMENTS, $event, $order, $e->by, $text, ['shipment_id' => $s->id, 'from' => $e->from?->value, 'to' => $e->to->value]);
    }

    public function handleShipmentRescheduled(ShipmentRescheduled $e): void
    {
        $this->log(self::SHIPMENTS, 'shipment.rescheduled', $e->shipment->order, $e->by, sprintf(
            'Pengiriman %s dijadwalkan ulang sebagai %s, kirim %s.',
            $e->previous->code, $e->shipment->code, tanggal($e->shipment->scheduled_date),
        ), ['shipment_id' => $e->shipment->id, 'previous_id' => $e->previous->id]);
    }

    public function handlePaymentRecorded(PaymentRecorded $e): void
    {
        $this->log(self::PAYMENTS, 'payment.recorded', $e->payment->order, $e->by, sprintf(
            'Pembayaran %s untuk %s dicatat (%s, tanggal %s).',
            rupiah($e->payment->amount), $e->payment->order->code, $e->payment->bank_name, tanggal($e->payment->paid_at),
        ), ['payment_id' => $e->payment->id, 'amount' => (string) $e->payment->amount]);
    }

    public function handlePaymentDeleted(PaymentDeleted $e): void
    {
        $this->log(self::PAYMENTS, 'payment.deleted', $e->payment->order, $e->by, sprintf(
            'Pembayaran %s untuk %s dihapus.', rupiah($e->payment->amount), $e->payment->order->code,
        ), ['payment_id' => $e->payment->id, 'amount' => (string) $e->payment->amount]);
    }

    public function handleStockRecorded(StockRecorded $e): void
    {
        $m = $e->movement;
        $note = $m->source_note ? " Catatan: {$m->source_note}" : '';

        $this->write(self::STOCK, 'stock.recorded', $m, $e->by, 'Stok masuk '.kg($m->qty_kg).' dicatat, tanggal '.tanggal($m->moved_at).".{$note}", $this->stockProperties($m));
    }

    public function handleStockAdjusted(StockAdjusted $e): void
    {
        $m = $e->movement;
        $signed = (bccomp((string) $m->qty_kg, '0', 2) > 0 ? '+' : '−').kg(ltrim((string) $m->qty_kg, '-'));

        $this->write(self::STOCK, 'stock.adjusted', $m, $e->by, "Penyesuaian stok {$signed} dicatat. Alasan: {$m->source_note}", $this->stockProperties($m));
    }

    /** @return array<string, mixed> */
    private function stockProperties(StockMovement $m): array
    {
        return ['movement_id' => $m->id, 'qty_kg' => (string) $m->qty_kg, 'moved_at' => $m->moved_at?->toDateString()];
    }

    private function total(Order $order): string
    {
        return rupiah($order->fresh()?->total_amount);
    }

    /** @param  array<string, mixed>  $properties */
    private function log(string $category, string $event, Order $order, ?User $by, string $description, array $properties = []): void
    {
        $this->write($category, $event, $order, $by, $description, ['order_code' => $order->code, ...$properties]);
    }

    /** @param  array<string, mixed>  $properties */
    private function write(string $category, string $event, Model $subject, ?User $by, string $description, array $properties): void
    {
        activity($category)
            ->event($event)
            ->performedOn($subject)
            ->causedBy($by)
            ->withProperties($properties)
            ->log($description);
    }
}
