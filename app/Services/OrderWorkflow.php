<?php

namespace App\Services;

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Events\OfferAcceptBlocked;
use App\Events\OfferAccepted;
use App\Events\OfferExpired;
use App\Events\OfferRejected;
use App\Events\OfferSent;
use App\Events\OrderCancelled;
use App\Events\OrderStatusChanged;
use App\Events\OrderSubmitted;
use App\Exceptions\DomainRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\User;
use App\Support\Settings;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Every order status change (PLAN §4) and every price offer (R2, R3) goes
 * through this class. Each method runs in one DB::transaction, locks the
 * order row first, re-reads the status under the lock, and refuses an
 * illegal move with a DomainRuleException whose Indonesian message the
 * controller flashes to the user.
 *
 * Money and weights are passed as decimal strings and multiplied with
 * bcmath; nothing goes through a float.
 *
 * Events (app/Events) are dispatched after the transaction commits:
 * OrderSubmitted, OfferSent, OfferAccepted, OfferRejected, OfferExpired,
 * OrderCancelled, and OrderStatusChanged for every status change.
 * OfferAcceptBlocked fires when an accept fails for lack of stock.
 */
class OrderWorkflow
{
    private const SCALE = 2;

    public function __construct(private StockService $stock) {}

    /**
     * B-03: a new order, Menunggu penawaran. It takes no stock (BB-07).
     *
     * `$data`: qty_kg, destination_regency, destination_address,
     * requested_date (nullable), notes (nullable). `$by` is the user who
     * entered it: the buyer, or the admin for a phone order (A-15).
     */
    public function submit(Customer $customer, array $data, User $by): Order
    {
        $qty = self::positive($data['qty_kg'] ?? null, 'Jumlah harus lebih dari 0 kg.');

        // HasCode reads the month's last code under a lock, but the first
        // order of a month has no row to lock, so two buyers submitting at
        // the same moment can pick the same code. The unique index refuses
        // the second insert; one retry then reads the new last code.
        for ($attempt = 1; ; $attempt++) {
            try {
                $order = DB::transaction(function () use ($customer, $data, $qty, $by) {
                    $order = new Order([
                        'customer_id' => $customer->id,
                        'qty_kg' => $qty,
                        'destination_regency' => $data['destination_regency'],
                        'destination_address' => $data['destination_address'],
                        'requested_date' => $data['requested_date'] ?? null,
                        'notes' => $data['notes'] ?? null,
                        'created_by' => $by->id,
                    ]);
                    $order->forceFill(['status' => OrderStatus::MenungguPenawaran])->save();

                    return $order;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 2 || ! self::isOrderCodeCollision($e)) {
                    throw $e;
                }

                continue;
            }

            break;
        }

        OrderSubmitted::dispatch($order, $by);

        return $order;
    }

    /**
     * A-05: send a price offer (BB-08). Allowed only while the order
     * canReceiveOffer() (R2). Any open offer is superseded first, so an
     * order never has two pending offers. total = qty × price (bcmath,
     * rounded half up to the rupiah cent).
     * `$validUntil` defaults to today + Settings::offerValidDays().
     */
    public function sendOffer(
        Order $order,
        string|int $pricePerKg,
        User $by,
        DateTimeInterface|string|null $validUntil = null,
        ?string $note = null,
    ): PriceOffer {
        $price = self::positive($pricePerKg, 'Harga per kg harus lebih dari Rp 0.');
        $validUntil = $validUntil === null
            ? today()->addDays(Settings::offerValidDays())
            : Carbon::parse($validUntil)->startOfDay();

        if ($validUntil->lt(today())) {
            throw new DomainRuleException('Tanggal berlaku penawaran tidak boleh sebelum hari ini.');
        }

        $offer = DB::transaction(function () use ($order, $price, $by, $validUntil, $note) {
            $locked = $this->lock($order);

            if (! $locked->status->canReceiveOffer()) {
                throw new DomainRuleException(sprintf(
                    'Penawaran tidak dapat dikirim: pesanan %s berstatus "%s". Penawaran hanya untuk pesanan yang menunggu penawaran atau ditolak pembeli.',
                    $locked->code,
                    $locked->status->label(),
                ));
            }

            // R2: at most one open offer per order.
            PriceOffer::where('order_id', $locked->id)->open()->update(['status' => OfferStatus::Superseded]);

            $offer = PriceOffer::create([
                'order_id' => $locked->id,
                'price_per_kg' => $price,
                'total_amount' => self::multiply((string) $locked->qty_kg, $price),
                'valid_until' => $validUntil->toDateString(),
                'admin_note' => $note,
                'offered_by' => $by->id,
            ]);

            $this->transition($locked, OrderStatus::Ditawarkan);

            return $offer;
        });

        $order->refresh();
        OfferSent::dispatch($offer->setRelation('order', $order), $by);

        return $offer;
    }

    /**
     * B-05, R3: the buyer accepts. Under the order lock it re-checks that
     * the order is Ditawarkan and the offer is still open and valid, then
     * StockService::assertAvailable() (which takes the stock lock) before
     * the order becomes Disetujui with its deal price (BB-09).
     *
     * Not enough stock: InsufficientStockException, nothing changes
     * (BB-10), and OfferAcceptBlocked tells the admin.
     * Ownership is checked by OrderPolicy@respond in the controller.
     */
    public function accept(PriceOffer $offer, User $by): Order
    {
        try {
            $order = DB::transaction(function () use ($offer, $by) {
                [$order, $offer] = $this->lockForResponse($offer);

                $this->stock->assertAvailable((string) $order->qty_kg);

                $offer->forceFill(['status' => OfferStatus::Accepted, 'responded_at' => now()])->save();

                $order->forceFill([
                    'agreed_price_per_kg' => $offer->price_per_kg,
                    'total_amount' => $offer->total_amount,
                    'approved_at' => now(),
                ]);
                $this->transition($order, OrderStatus::Disetujui);

                OfferAccepted::dispatch($offer->setRelation('order', $order), $by);

                return $order;
            });
        } catch (InsufficientStockException $e) {
            OfferAcceptBlocked::dispatch($offer->fresh('order'), $by, $e);

            throw $e;
        }

        $offer->refresh();

        return $order;
    }

    /** B-05: the buyer rejects; the reason is optional. The admin may then offer again (BB-11). */
    public function reject(PriceOffer $offer, User $by, ?string $reason = null): Order
    {
        $reason = self::clean($reason);

        $order = DB::transaction(function () use ($offer, $by, $reason) {
            [$order, $offer] = $this->lockForResponse($offer);

            $offer->forceFill([
                'status' => OfferStatus::Rejected,
                'reject_reason' => $reason,
                'responded_at' => now(),
            ])->save();

            $this->transition($order, OrderStatus::DitolakPembeli);

            OfferRejected::dispatch($offer->setRelation('order', $order), $by);

            return $order;
        });

        $offer->refresh();

        return $order;
    }

    /**
     * B-09: the buyer cancels before accepting (isCancellableByBuyer()).
     * An open offer is closed as rejected: the buyer declined it.
     */
    public function cancelByBuyer(Order $order, User $by, ?string $reason = null): Order
    {
        return $this->cancel($order, $by, self::clean($reason), byBuyer: true);
    }

    /**
     * A-04, R6: the admin rejects or cancels an order before dispatch
     * (isCancellableByAdmin()). Leaving Disetujui / Dijadwalkan frees the
     * allocation, since allocation is derived from those statuses (R1). A
     * scheduled shipment is marked cancelled so it no longer holds its
     * vehicle and driver. An open offer is closed as superseded.
     */
    public function cancelByAdmin(Order $order, User $by, ?string $reason = null): Order
    {
        return $this->cancel($order, $by, self::clean($reason), byBuyer: false);
    }

    /**
     * Q4, T3.6: open offers whose last valid day has passed become expired,
     * and their orders go back to Menunggu penawaran so the admin can offer
     * again. Each offer is handled in its own transaction under the order
     * lock, so an accept racing with this sees a consistent state.
     *
     * @return int the number of offers expired
     */
    public function expireOffers(?DateTimeInterface $now = null): int
    {
        $now ??= now();
        $expired = 0;

        PriceOffer::query()->expiredBy($now)->orderBy('id')->pluck('id')->each(function (int $id) use ($now, &$expired) {
            $offer = DB::transaction(function () use ($id, $now) {
                $offer = PriceOffer::findOrFail($id);
                $order = $this->lock($offer->order()->firstOrFail());
                $offer = PriceOffer::whereKey($id)->lockForUpdate()->firstOrFail();

                if (! $offer->status->isOpen() || ! $offer->isPastValidity($now)) {
                    return null;
                }

                $offer->forceFill(['status' => OfferStatus::Expired])->save();

                if ($order->status === OrderStatus::Ditawarkan) {
                    $this->transition($order, OrderStatus::MenungguPenawaran);
                }

                return $offer->setRelation('order', $order);
            });

            if ($offer !== null) {
                $expired++;
                OfferExpired::dispatch($offer);
            }
        });

        return $expired;
    }

    /**
     * For ShipmentService (T4.1), inside its own transaction: the order is
     * scheduled for delivery (Disetujui → Dijadwalkan).
     */
    public function markScheduled(Order $order): Order
    {
        return $this->move($order, OrderStatus::Dijadwalkan);
    }

    /** For ShipmentService::dispatch() (T4.1, R5): Dijadwalkan → Dalam pengiriman. */
    public function markDispatched(Order $order): Order
    {
        return $this->move($order, OrderStatus::DalamPengiriman);
    }

    /** For ShipmentService::complete() (T4.1): Dalam pengiriman → Selesai, with completed_at. */
    public function markCompleted(Order $order): Order
    {
        return $this->move($order, OrderStatus::Selesai, ['completed_at' => now()]);
    }

    private function cancel(Order $order, User $by, ?string $reason, bool $byBuyer): Order
    {
        $locked = DB::transaction(function () use ($order, $by, $reason, $byBuyer) {
            $locked = $this->lock($order);

            $allowed = $byBuyer ? $locked->status->isCancellableByBuyer() : $locked->status->isCancellableByAdmin();

            if (! $allowed) {
                throw new DomainRuleException($byBuyer
                    ? "Pesanan {$locked->code} tidak dapat dibatalkan lagi karena penawarannya sudah Anda setujui. Hubungi admin bila perlu."
                    : "Pesanan {$locked->code} tidak dapat dibatalkan: statusnya \"{$locked->status->label()}\".");
            }

            PriceOffer::where('order_id', $locked->id)->open()->update($byBuyer
                ? ['status' => OfferStatus::Rejected, 'responded_at' => now()]
                : ['status' => OfferStatus::Superseded]);

            $locked->shipment()->whereNull('cancelled_at')->update(['cancelled_at' => now()]);

            $locked->forceFill([
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancel_reason' => $reason,
            ]);
            $this->transition($locked, OrderStatus::Dibatalkan);

            OrderCancelled::dispatch($locked, $by, $byBuyer);

            return $locked;
        });

        $order->refresh();

        return $locked;
    }

    /** @param  array<string, mixed>  $attributes */
    private function move(Order $order, OrderStatus $to, array $attributes = []): Order
    {
        $locked = DB::transaction(function () use ($order, $to, $attributes) {
            $locked = $this->lock($order);
            $locked->forceFill($attributes);
            $this->transition($locked, $to);

            return $locked;
        });

        $order->refresh();

        return $locked;
    }

    /**
     * Lock the order, then the offer, and check the offer can still be
     * answered: the order is Ditawarkan, the offer is its open one, and the
     * offer's last valid day has not passed.
     *
     * @return array{Order, PriceOffer}
     */
    private function lockForResponse(PriceOffer $offer): array
    {
        $order = $this->lock($offer->order()->firstOrFail());
        $offer = PriceOffer::whereKey($offer->id)->lockForUpdate()->firstOrFail();

        if ($order->status !== OrderStatus::Ditawarkan || ! $offer->status->isOpen()) {
            throw new DomainRuleException("Penawaran untuk pesanan {$order->code} sudah tidak menunggu respons.");
        }

        if ($offer->isPastValidity()) {
            throw new DomainRuleException(sprintf(
                'Penawaran untuk pesanan %s sudah kedaluwarsa (berlaku hingga %s). Tunggu penawaran baru dari admin.',
                $order->code,
                tanggal($offer->valid_until),
            ));
        }

        return [$order, $offer];
    }

    /** Re-read the order with a row lock held until the transaction ends. */
    private function lock(Order $order): Order
    {
        return Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    /** The only place an order's status is written. */
    private function transition(Order $order, OrderStatus $to): void
    {
        $from = $order->status;

        if (! $from->canTransitionTo($to)) {
            throw new DomainRuleException(sprintf(
                'Status pesanan %s tidak dapat diubah dari "%s" ke "%s".',
                $order->code,
                $from->label(),
                $to->label(),
            ));
        }

        $order->forceFill(['status' => $to])->save();

        OrderStatusChanged::dispatch($order, $from, $to);
    }

    private static function isOrderCodeCollision(UniqueConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        // SQLite: "UNIQUE constraint failed: orders.code"; MySQL: "... for key 'orders.orders_code_unique'".
        return str_contains($message, 'orders.code') || str_contains($message, 'orders_code_unique');
    }

    /**
     * qty × price in rupiah, rounded half up to 2 decimals. Both inputs have
     * at most 2 decimals, so the exact product has at most 4; bcmul alone
     * would truncate (12345.67 × 5250.50 = 64820940.335 → .33, not .34).
     */
    public static function multiply(string $qtyKg, string $pricePerKg): string
    {
        return bcadd(bcmul($qtyKg, $pricePerKg, 4), '0.005', self::SCALE);
    }

    /** A positive amount as a 2-decimal string. */
    private static function positive(mixed $value, string $message): string
    {
        if (is_float($value)) {
            $value = number_format($value, self::SCALE, '.', '');
        }

        $value = trim((string) $value);

        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException("Invalid amount [{$value}]: use a number with at most two decimals.");
        }

        $value = bcadd($value, '0', self::SCALE);

        if (bccomp($value, '0', self::SCALE) <= 0) {
            throw new DomainRuleException($message);
        }

        return $value;
    }

    private static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
