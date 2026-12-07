<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\StockMovementType;
use App\Events\StockAdjusted;
use App\Events\StockRecorded;
use App\Exceptions\DomainRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * The stock ledger and the R1 figures. All quantities are kg, passed and
 * returned as decimal strings with two places ("12500.00"); arithmetic uses
 * bcmath so no float rounding creeps in.
 *
 *   on hand   = Σ in − Σ out + Σ adjustment (signed)
 *   allocated = Σ qty of orders in Disetujui or Dijadwalkan
 *   available = on hand − allocated
 *
 * Concurrency. Every write that can lower available stock (an accepted offer
 * through assertAvailable(), an adjustment, a stock-out) first takes the same
 * row lock: `SELECT ... FROM locks WHERE name = 'stock' FOR UPDATE`. See
 * lockLedger() for why that is enough.
 */
class StockService
{
    private const SCALE = 2;

    public function onHand(): string
    {
        return $this->sumOnHand(locking: false);
    }

    public function allocated(): string
    {
        return $this->sumAllocated(locking: false);
    }

    public function available(): string
    {
        return bcsub($this->onHand(), $this->allocated(), self::SCALE);
    }

    /**
     * All three figures from one pair of queries.
     *
     * @return array{on_hand: string, allocated: string, available: string}
     */
    public function summary(): array
    {
        $onHand = $this->onHand();
        $allocated = $this->allocated();

        return [
            'on_hand' => $onHand,
            'allocated' => $allocated,
            'available' => bcsub($onHand, $allocated, self::SCALE),
        ];
    }

    /** True when available stock is below the threshold (DESIGN §2 "Stok menipis"). */
    public function isLow(string|int|float $thresholdKg): bool
    {
        return bccomp($this->available(), self::normalize($thresholdKg), self::SCALE) < 0;
    }

    /**
     * R3: throw unless `$qtyKg` can still be allocated.
     *
     * Must run inside the caller's DB::transaction, before the caller writes
     * the allocation (e.g. sets the order to Disetujui), so the lock is held
     * until that write commits. Throws InsufficientStockException otherwise.
     */
    public function assertAvailable(string|int|float $qtyKg): void
    {
        $qty = self::positive($qtyKg);

        if (DB::transactionLevel() === 0) {
            throw new LogicException('StockService::assertAvailable() must be called inside DB::transaction().');
        }

        $this->lockLedger();

        $available = bcsub($this->sumOnHand(locking: true), $this->sumAllocated(locking: true), self::SCALE);

        if (bccomp($qty, $available, self::SCALE) > 0) {
            throw new InsufficientStockException($qty, $available);
        }
    }

    /** BB-12: stock bought from farmers arrives. Raises on hand and available. */
    public function recordIn(string|int|float $qtyKg, DateTimeInterface|string $date, ?string $note, User $by): StockMovement
    {
        $qty = self::positive($qtyKg);

        return DB::transaction(function () use ($qty, $date, $note, $by) {
            $this->lockLedger();

            $movement = StockMovement::create([
                'type' => StockMovementType::In,
                'qty_kg' => $qty,
                'moved_at' => Carbon::parse($date)->toDateString(),
                'source_note' => $note,
                'recorded_by' => $by->id,
            ]);

            StockRecorded::dispatch($movement, $by);

            return $movement;
        });
    }

    /**
     * A signed correction (shrinkage, recount). It may not push on-hand
     * below what is already allocated to accepted orders.
     */
    public function recordAdjustment(string|int|float $signedQtyKg, string $note, User $by, DateTimeInterface|string|null $date = null): StockMovement
    {
        $qty = self::normalize($signedQtyKg);

        if (bccomp($qty, '0', self::SCALE) === 0) {
            throw new DomainRuleException('Jumlah penyesuaian tidak boleh nol.');
        }

        return DB::transaction(function () use ($qty, $note, $by, $date) {
            $this->lockLedger();

            $newOnHand = bcadd($this->sumOnHand(locking: true), $qty, self::SCALE);
            $allocated = $this->sumAllocated(locking: true);

            if (bccomp($newOnHand, $allocated, self::SCALE) < 0) {
                throw new DomainRuleException(sprintf(
                    'Penyesuaian ditolak: stok di gudang akan menjadi %s, lebih kecil dari stok yang sudah dialokasikan (%s).',
                    kg($newOnHand),
                    kg($allocated),
                ));
            }

            $movement = StockMovement::create([
                'type' => StockMovementType::Adjustment,
                'qty_kg' => $qty,
                'moved_at' => Carbon::parse($date ?? now())->toDateString(),
                'source_note' => $note,
                'recorded_by' => $by->id,
            ]);

            StockAdjusted::dispatch($movement, $by);

            return $movement;
        });
    }

    /**
     * R5: the stock-out row for a dispatched shipment, for the order's qty.
     * Idempotent: a second call returns the row the first call wrote (the
     * unique index on stock_movements.shipment_id backs this up).
     * ShipmentService::dispatch() calls it inside its own transaction.
     */
    public function recordOutForShipment(Shipment $shipment, ?User $by = null): StockMovement
    {
        $by ??= auth()->user();

        if (! $by instanceof User) {
            throw new LogicException('recordOutForShipment() needs the user who dispatched the shipment.');
        }

        return DB::transaction(function () use ($shipment, $by) {
            $this->lockLedger();

            $existing = StockMovement::where('shipment_id', $shipment->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($shipment->isCancelled()) {
                throw new DomainRuleException("Pengiriman {$shipment->code} sudah dibatalkan.");
            }

            $qty = self::normalize($shipment->order()->value('qty_kg'));
            $onHand = $this->sumOnHand(locking: true);

            if (bccomp($qty, $onHand, self::SCALE) > 0) {
                throw new InsufficientStockException($qty, $onHand);
            }

            return StockMovement::create([
                'type' => StockMovementType::Out,
                'qty_kg' => $qty,
                'moved_at' => ($shipment->departed_at ?? now())->toDateString(),
                'source_note' => "Pengiriman {$shipment->code}",
                'shipment_id' => $shipment->id,
                'recorded_by' => $by->id,
            ]);
        });
    }

    /**
     * Take the stock mutex for the rest of the current transaction.
     *
     * What it locks: the single row `locks.name = 'stock'`, with
     * SELECT ... FOR UPDATE. On InnoDB that is an exclusive row lock held
     * until COMMIT or ROLLBACK.
     *
     * Why that is enough: every code path that can lower available stock
     * (assertAvailable() before an accept, recordAdjustment(),
     * recordOutForShipment()) and recordIn() takes this lock first, so those
     * transactions run one after another. Two buyers accepting at the same
     * moment both reach assertAvailable(): the second blocks on this row
     * until the first has committed its order as Disetujui, then re-reads
     * the sums and sees that allocation. Locking one known row avoids the
     * gaps a range lock would leave (an INSERT of a new order or movement, or
     * an empty ledger) and keeps a single lock order, so no deadlock.
     *
     * The sums read after the lock use a locking read (FOR SHARE), which
     * always sees the latest committed rows. A plain SELECT could return the
     * transaction's REPEATABLE READ snapshot taken before the lock was
     * granted, which would be stale.
     *
     * Releasing allocation (cancelling an order) only raises available
     * stock, so it does not need the lock. SQLite has no row locks; it
     * serialises writers on the whole database instead, and the grammar
     * drops FOR UPDATE.
     */
    public function lockLedger(): void
    {
        $row = DB::table('locks')->where('name', 'stock')->lockForUpdate()->first();

        if ($row === null) {
            DB::table('locks')->insertOrIgnore(['name' => 'stock']);
            DB::table('locks')->where('name', 'stock')->lockForUpdate()->first();
        }
    }

    private function sumOnHand(bool $locking): string
    {
        $query = DB::table('stock_movements')->selectRaw(
            'COALESCE(SUM(CASE WHEN type = ? THEN -qty_kg ELSE qty_kg END), 0) AS total',
            [StockMovementType::Out->value],
        );

        if ($locking) {
            $query->sharedLock();
        }

        return self::fromDatabase($query->value('total'));
    }

    private function sumAllocated(bool $locking): string
    {
        $query = DB::table('orders')
            ->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, OrderStatus::allocatedStatuses()))
            ->selectRaw('COALESCE(SUM(qty_kg), 0) AS total');

        if ($locking) {
            $query->sharedLock();
        }

        return self::fromDatabase($query->value('total'));
    }

    /** MySQL returns DECIMAL sums as strings; SQLite may return a float. */
    private static function fromDatabase(mixed $value): string
    {
        if ($value === null) {
            return '0.00';
        }

        if (is_float($value)) {
            return number_format($value, self::SCALE, '.', '');
        }

        return bcadd((string) $value, '0', self::SCALE);
    }

    /** A kg amount as a 2-decimal string. Rejects non-numbers and more than 2 decimals. */
    private static function normalize(string|int|float $value): string
    {
        if (is_float($value)) {
            $value = number_format($value, self::SCALE, '.', '');
        }

        $value = trim((string) $value);

        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException("Invalid kg amount [{$value}]: use a number with at most two decimals.");
        }

        return bcadd($value, '0', self::SCALE);
    }

    private static function positive(string|int|float $value): string
    {
        $qty = self::normalize($value);

        if (bccomp($qty, '0', self::SCALE) <= 0) {
            throw new DomainRuleException('Jumlah harus lebih dari 0 kg.');
        }

        return $qty;
    }
}
