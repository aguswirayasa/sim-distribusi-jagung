<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Events\ShipmentRescheduled;
use App\Events\ShipmentStatusChanged;
use App\Exceptions\DomainRuleException;
use App\Exceptions\ShipmentRuleException;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Deliveries (A-08): schedule (R4), dispatch (R5) and complete, plus a
 * reschedule before departure. Every method runs in one DB::transaction.
 *
 * This class never writes orders.status. Inside its own transaction it asks
 * OrderWorkflow: schedule() → markScheduled(), dispatch() → markDispatched()
 * after StockService::recordOutForShipment(), complete() → markCompleted().
 * A skip or a step back throws DomainRuleException (BB-17) and the whole
 * change rolls back. Cancelling a scheduled order is OrderWorkflow::cancelByAdmin().
 *
 * Lock order, the same everywhere: the order row, then the shipment row,
 * then the vehicle and driver rows, then (in StockService) the stock ledger.
 *
 * Every status a shipment enters writes a shipment_status_logs row and fires
 * ShipmentStatusChanged after commit.
 */
class ShipmentService
{
    public function __construct(
        private OrderWorkflow $workflow,
        private StockService $stock,
    ) {}

    /**
     * R4: put a Disetujui order on a vehicle with a driver. The order qty must
     * fit the vehicle (BB-14); the vehicle and the driver must be active and
     * not on another active, unfinished shipment (BB-15). Everything is
     * re-checked under the order, vehicle and driver locks.
     */
    public function schedule(
        Order $order,
        Vehicle $vehicle,
        Driver $driver,
        DateTimeInterface|string $date,
        User $by,
        ?string $notes = null,
    ): Shipment {
        $date = $this->scheduledDate($date);

        return $this->writing(function () use ($order, $vehicle, $driver, $date, $by, $notes) {
            $order = $this->lockOrder($order);

            if ($order->status !== OrderStatus::Disetujui) {
                throw new DomainRuleException(sprintf(
                    'Pesanan %s tidak dapat dijadwalkan: statusnya "%s". Hanya pesanan yang sudah disetujui yang dapat dijadwalkan.',
                    $order->code,
                    $order->status->label(),
                ));
            }

            $this->assertNoActiveShipment($order);
            [$vehicle, $driver] = $this->lockFleet($vehicle, $driver, $order);

            $shipment = $this->createShipment($order, $vehicle, $driver, $date, $by, $notes);
            $this->log($shipment, ShipmentStatus::Dijadwalkan, $by);
            $this->workflow->markScheduled($order);

            ShipmentStatusChanged::dispatch($shipment, null, ShipmentStatus::Dijadwalkan, $by);

            return $shipment;
        });
    }

    /**
     * Change the vehicle, driver or date of a shipment that has not left.
     * The scheduled row is cancelled (kept for the order's history, so a
     * printed surat jalan for it is void) and a new row with a new code takes
     * its place. The order stays Dijadwalkan. The same R4 checks apply; the
     * current vehicle and driver may be kept.
     */
    public function reschedule(
        Shipment $shipment,
        Vehicle $vehicle,
        Driver $driver,
        DateTimeInterface|string $date,
        User $by,
        ?string $notes = null,
    ): Shipment {
        $date = $this->scheduledDate($date);

        return $this->writing(function () use ($shipment, $vehicle, $driver, $date, $by, $notes) {
            $order = $this->lockOrder($shipment->order()->firstOrFail());
            $previous = $this->lockShipment($shipment);

            if ($previous->isCancelled() || $previous->status !== ShipmentStatus::Dijadwalkan || $order->status !== OrderStatus::Dijadwalkan) {
                throw new DomainRuleException("Jadwal pengiriman {$previous->code} tidak dapat diubah lagi: hanya pengiriman yang belum berangkat yang dapat dijadwalkan ulang.");
            }

            $previous->forceFill(['cancelled_at' => now()])->save();
            [$vehicle, $driver] = $this->lockFleet($vehicle, $driver, $order);

            $new = $this->createShipment($order, $vehicle, $driver, $date, $by, $notes);
            $this->log($new, ShipmentStatus::Dijadwalkan, $by, "Jadwal ulang dari {$previous->code}.");

            ShipmentRescheduled::dispatch($previous, $new, $by);

            return $new;
        });
    }

    /**
     * R5 (BB-16): Dijadwalkan → Dalam pengiriman. The stock-out row,
     * departed_at, the status log and the order's Dalam pengiriman are
     * written in one transaction. On hand goes down by the order qty;
     * available stock does not change, because that qty was already
     * allocated.
     *
     * Idempotent: on a shipment that is already Dalam pengiriman (a double
     * click) it changes nothing and returns the shipment. From Selesai it is
     * a step back and throws (BB-17).
     */
    public function dispatch(Shipment $shipment, User $by, ?string $note = null): Shipment
    {
        return $this->move($shipment, ShipmentStatus::DalamPengiriman, $by, $note);
    }

    /**
     * Dalam pengiriman → Selesai: delivered_at, the order → Selesai with
     * completed_at. From Dijadwalkan it is a skip and throws (BB-17); on a
     * shipment already Selesai it changes nothing.
     */
    public function complete(Shipment $shipment, User $by, ?string $note = null): Shipment
    {
        return $this->move($shipment, ShipmentStatus::Selesai, $by, $note);
    }

    /**
     * The "next status" button posts the status it expects to reach, so two
     * clicks on the same button can never move a shipment two steps.
     */
    public function advance(Shipment $shipment, ShipmentStatus $to, User $by, ?string $note = null): Shipment
    {
        if ($to === ShipmentStatus::Dijadwalkan) {
            return $this->move($shipment, $to, $by, $note);
        }

        return $to === ShipmentStatus::DalamPengiriman
            ? $this->dispatch($shipment, $by, $note)
            : $this->complete($shipment, $by, $note);
    }

    private function move(Shipment $shipment, ShipmentStatus $to, User $by, ?string $note): Shipment
    {
        $note = self::clean($note);

        $moved = DB::transaction(function () use ($shipment, $to, $by, $note) {
            $order = $this->lockOrder($shipment->order()->firstOrFail());
            $shipment = $this->lockShipment($shipment);
            $from = $shipment->status;

            if ($shipment->isCancelled()) {
                throw new DomainRuleException("Pengiriman {$shipment->code} sudah dibatalkan; statusnya tidak dapat diubah.");
            }

            if ($from === $to) {
                return $shipment; // already there: a repeated click changes nothing
            }

            if (! $from->canTransitionTo($to)) {
                throw new DomainRuleException(sprintf(
                    'Status pengiriman %s tidak dapat diubah dari "%s" ke "%s". Status hanya maju satu langkah: Dijadwalkan → Dalam pengiriman → Selesai.',
                    $shipment->code,
                    $from->label(),
                    $to->label(),
                ));
            }

            if ($to === ShipmentStatus::DalamPengiriman) {
                $shipment->forceFill(['status' => $to, 'departed_at' => now()]);
                $this->stock->recordOutForShipment($shipment, $by);
                $shipment->save();
                $this->workflow->markDispatched($order);
            } else {
                $shipment->forceFill(['status' => $to, 'delivered_at' => now()])->save();
                $this->workflow->markCompleted($order);
            }

            $this->log($shipment, $to, $by, $note);

            ShipmentStatusChanged::dispatch($shipment, $from, $to, $by);

            return $shipment;
        });

        $shipment->refresh();

        return $moved;
    }

    private function createShipment(Order $order, Vehicle $vehicle, Driver $driver, Carbon $date, User $by, ?string $notes): Shipment
    {
        $shipment = new Shipment([
            'order_id' => $order->id,
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'scheduled_date' => $date->toDateString(),
            'notes' => self::clean($notes),
            'scheduled_by' => $by->id,
        ]);
        $shipment->forceFill(['status' => ShipmentStatus::Dijadwalkan])->save();

        return $shipment->setRelation('order', $order)->setRelation('vehicle', $vehicle)->setRelation('driver', $driver);
    }

    /** One active shipment per order (backed by the unique index on shipments.active_order_id). */
    private function assertNoActiveShipment(Order $order): void
    {
        $existing = Shipment::where('order_id', $order->id)->whereNull('cancelled_at')->lockForUpdate()->value('code');

        if ($existing !== null) {
            throw new DomainRuleException("Pesanan {$order->code} sudah dijadwalkan pada pengiriman {$existing}.");
        }
    }

    /**
     * Lock the vehicle, then the driver, and check R4 for both. Every
     * scheduler locks these rows before looking for their active shipments,
     * so two admins cannot put the same truck on two orders at once.
     *
     * The current shipment is ignored (reschedule() has already cancelled
     * it), so a reschedule may keep its vehicle or driver.
     *
     * @return array{Vehicle, Driver}
     */
    private function lockFleet(Vehicle $vehicle, Driver $driver, Order $order): array
    {
        $vehicle = Vehicle::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
        $driver = Driver::whereKey($driver->getKey())->lockForUpdate()->firstOrFail();

        if (! $vehicle->is_active) {
            throw new ShipmentRuleException("Kendaraan {$vehicle->plate_number} tidak aktif.", 'vehicle_id');
        }

        if (bccomp((string) $order->qty_kg, (string) $vehicle->capacity_kg, 2) > 0) {
            throw new ShipmentRuleException(sprintf(
                'Jumlah pesanan %s melebihi kapasitas kendaraan %s (%s). Pilih kendaraan yang lebih besar.',
                kg($order->qty_kg),
                $vehicle->plate_number,
                kg($vehicle->capacity_kg),
            ), 'vehicle_id');
        }

        $busy = $vehicle->shipments()->active()->value('code');
        if ($busy !== null) {
            throw new ShipmentRuleException("Kendaraan {$vehicle->plate_number} sedang dipakai pengiriman {$busy} yang belum selesai.", 'vehicle_id');
        }

        if (! $driver->is_active) {
            throw new ShipmentRuleException("Pengemudi {$driver->name} tidak aktif.", 'driver_id');
        }

        $busy = $driver->shipments()->active()->value('code');
        if ($busy !== null) {
            throw new ShipmentRuleException("Pengemudi {$driver->name} sedang bertugas pada pengiriman {$busy} yang belum selesai.", 'driver_id');
        }

        return [$vehicle, $driver];
    }

    private function log(Shipment $shipment, ShipmentStatus $status, User $by, ?string $note = null): void
    {
        ShipmentStatusLog::create([
            'shipment_id' => $shipment->id,
            'status' => $status,
            'changed_by' => $by->id,
            'changed_at' => now(),
            'note' => $note,
        ]);
    }

    /**
     * Run a write that inserts a shipment. HasCode can pick the same KRM code
     * for the first two shipments of a month; the unique index refuses the
     * second and one retry reads the new last code. A collision on
     * active_order_id means another admin scheduled the order first.
     */
    private function writing(callable $write): Shipment
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($write);
            } catch (UniqueConstraintViolationException $e) {
                if (str_contains($e->getMessage(), 'active_order_id')) {
                    throw new DomainRuleException('Pesanan ini baru saja dijadwalkan oleh admin lain. Muat ulang halaman.');
                }

                $codeCollision = str_contains($e->getMessage(), 'shipments.code') || str_contains($e->getMessage(), 'shipments_code_unique');

                if ($attempt >= 2 || ! $codeCollision) {
                    throw $e;
                }
            }
        }
    }

    private function scheduledDate(DateTimeInterface|string $date): Carbon
    {
        $date = Carbon::parse($date)->startOfDay();

        if ($date->lt(today())) {
            throw new ShipmentRuleException('Tanggal kirim tidak boleh sebelum hari ini.', 'scheduled_date');
        }

        return $date;
    }

    private function lockOrder(Order $order): Order
    {
        return Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    private function lockShipment(Shipment $shipment): Shipment
    {
        return Shipment::whereKey($shipment->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
