<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\PaymentDeleted;
use App\Events\PaymentRecorded;
use App\Exceptions\DomainRuleException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Payments (A-09, R7). The buyer transfers money outside the app; the admin
 * records each transfer, in full or in parts, against the order's deal
 * total. What has been paid, the remaining balance and the payment status
 * are computed from the payments rows every time, never stored.
 *
 * Money is passed and returned as 2-decimal rupiah strings and handled with
 * bcmath. record() and delete() lock the order row, so two admins recording
 * at the same moment cannot pay an order past its total.
 *
 * Proof images live on the private `local` disk under payment-proofs/{order}
 * and are served only through the authorised proof routes (T4.6).
 */
class PaymentService
{
    private const SCALE = 2;

    public const PROOF_DISK = 'local';

    /**
     * Raw SQL for an order's paid amount, for selects and filters on `orders`.
     * Reports (M5) can reuse it: `->selectRaw(PaymentService::PAID_SQL.' as paid_amount')`.
     */
    public const PAID_SQL = '(select coalesce(sum(payments.amount), 0) from payments where payments.order_id = orders.id)';

    /**
     * R7: record a transfer. Only for an order with a deal price (accepted at
     * some point); the amount must be > 0 and, with what was paid before,
     * may not exceed the order total (BB-19). Partial → Sebagian (BB-18);
     * the remainder → Lunas (BB-20).
     */
    public function record(
        Order $order,
        string|int $amount,
        DateTimeInterface|string $paidAt,
        string $bank,
        ?string $reference,
        User $by,
        ?UploadedFile $proof = null,
        ?string $notes = null,
    ): Payment {
        $amount = self::positive($amount);
        $paidAt = Carbon::parse($paidAt)->startOfDay();

        if ($paidAt->gt(today())) {
            throw new DomainRuleException('Tanggal bayar tidak boleh setelah hari ini.');
        }

        $path = null;
        // Set when the payment row commits. After-commit listeners (PaymentRecorded) run
        // inside the commit, so an exception from one also reaches the catch below; the
        // proof of a committed payment must then stay (Codex finding on PR #6).
        $committed = false;

        try {
            return DB::transaction(function () use ($order, $amount, $paidAt, $bank, $reference, $by, $proof, $notes, &$path, &$committed) {
                $order = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();

                if ($order->total_amount === null) {
                    throw new DomainRuleException("Pesanan {$order->code} belum punya harga kesepakatan, jadi belum ada yang perlu dibayar.");
                }

                $balance = bcsub((string) $order->total_amount, $this->sumPaid($order->id), self::SCALE);

                if (bccomp($balance, '0', self::SCALE) <= 0) {
                    throw new DomainRuleException("Pesanan {$order->code} sudah lunas.");
                }

                if (bccomp($amount, $balance, self::SCALE) > 0) {
                    throw new DomainRuleException(sprintf(
                        'Jumlah %s melebihi sisa tagihan pesanan %s (%s).',
                        rupiah($amount),
                        $order->code,
                        rupiah($balance),
                    ));
                }

                $path = $proof?->store("payment-proofs/{$order->id}", self::PROOF_DISK) ?: null;

                $payment = Payment::create([
                    'order_id' => $order->id,
                    'paid_at' => $paidAt->toDateString(),
                    'amount' => $amount,
                    'bank_name' => trim($bank),
                    'reference_no' => self::clean($reference),
                    'proof_path' => $path,
                    'notes' => self::clean($notes),
                    'recorded_by' => $by->id,
                ]);

                // Registered before the event, so it runs first: callbacks run in order.
                // Inside a caller's transaction both wait for the outermost commit.
                DB::afterCommit(function () use (&$committed) {
                    $committed = true;
                });

                PaymentRecorded::dispatch($payment->setRelation('order', $order), $by);

                return $payment;
            });
        } catch (Throwable $e) {
            // Only a payment that never committed leaves its uploaded file behind.
            if ($path !== null && ! $committed) {
                Storage::disk(self::PROOF_DISK)->delete($path);
            }

            throw $e;
        }
    }

    /**
     * Delete a payment recorded by mistake. Only the order's latest payment
     * (highest id) may go, so the history stays in order. Its proof file is
     * removed after the delete commits.
     */
    public function delete(Payment $payment, User $by): void
    {
        DB::transaction(function () use ($payment, $by) {
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $latest = Payment::where('order_id', $order->id)->max('id');

            if ((int) $latest !== $payment->id) {
                throw new DomainRuleException("Hanya pembayaran terakhir pesanan {$order->code} yang dapat dihapus.");
            }

            $payment->delete();

            if ($payment->proof_path !== null) {
                DB::afterCommit(fn () => Storage::disk(self::PROOF_DISK)->delete($payment->proof_path));
            }

            PaymentDeleted::dispatch($payment->setRelation('order', $order), $by);
        });
    }

    /** Sum of the order's payments. Uses `paid_amount` when withPaid() selected it. */
    public function paid(Order $order): string
    {
        if (array_key_exists('paid_amount', $order->getAttributes())) {
            return self::fromDatabase($order->getAttribute('paid_amount'));
        }

        return $this->sumPaid($order->id);
    }

    /** Total − paid; "0.00" when the order has no deal price. */
    public function balance(Order $order): string
    {
        if ($order->total_amount === null) {
            return '0.00';
        }

        return bcsub((string) $order->total_amount, $this->paid($order), self::SCALE);
    }

    /** Belum bayar / Sebagian / Lunas, or null when there is no deal price yet. */
    public function status(Order $order): ?PaymentStatus
    {
        return $order->total_amount === null
            ? null
            : PaymentStatus::fromAmounts($this->paid($order), (string) $order->total_amount);
    }

    /**
     * Everything an order page shows, from one sum.
     *
     * @return array{total: ?string, paid: string, balance: string, status: ?PaymentStatus}
     */
    public function summary(Order $order): array
    {
        $paid = $this->paid($order);
        $total = $order->total_amount === null ? null : (string) $order->total_amount;

        return [
            'total' => $total,
            'paid' => $paid,
            'balance' => $total === null ? '0.00' : bcsub($total, $paid, self::SCALE),
            'status' => $total === null ? null : PaymentStatus::fromAmounts($paid, $total),
        ];
    }

    /**
     * Adds `paid_amount` to every order row, for lists.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public static function withPaid(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('orders.*');
        }

        return $query->selectRaw(self::PAID_SQL.' as paid_amount');
    }

    /**
     * Receivables: orders that owe money. A deal price, not cancelled, and
     * paid < total. Each row has `paid_amount`. A cancelled order is never
     * a receivable, even if it was accepted first.
     *
     * @return Builder<Order>
     */
    public static function receivables(): Builder
    {
        return self::withPaid(Order::query())
            ->whereNotNull('orders.total_amount')
            ->whereIn('orders.status', self::receivableStatuses())
            ->whereRaw('orders.total_amount > '.self::PAID_SQL);
    }

    /** Σ balance of receivables(), optionally for one customer. */
    public function outstandingTotal(?Customer $customer = null): string
    {
        $value = DB::query()
            ->fromSub(self::receivables()->when($customer, fn ($q) => $q->where('orders.customer_id', $customer->id)), 'r')
            ->selectRaw('coalesce(sum(total_amount - paid_amount), 0) as total')
            ->value('total');

        return self::fromDatabase($value);
    }

    /**
     * Order statuses that carry money owed: accepted, through to delivered.
     *
     * @return list<OrderStatus>
     */
    public static function receivableStatuses(): array
    {
        return array_values(array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->hasDealPrice()));
    }

    private function sumPaid(int $orderId): string
    {
        return self::fromDatabase(Payment::where('order_id', $orderId)->sum('amount'));
    }

    /** MySQL returns DECIMAL sums as strings; SQLite may return a float or int. */
    private static function fromDatabase(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }

        if (is_float($value)) {
            return number_format($value, self::SCALE, '.', '');
        }

        return bcadd((string) $value, '0', self::SCALE);
    }

    /** A positive rupiah amount as a 2-decimal string. */
    private static function positive(string|int $value): string
    {
        $value = trim((string) $value);

        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException("Invalid amount [{$value}]: use a number with at most two decimals.");
        }

        $value = bcadd($value, '0', self::SCALE);

        if (bccomp($value, '0', self::SCALE) <= 0) {
            throw new DomainRuleException('Jumlah pembayaran harus lebih dari Rp 0.');
        }

        return $value;
    }

    private static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
