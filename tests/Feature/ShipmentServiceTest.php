<?php

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\StockMovementType;
use App\Events\OrderStatusChanged;
use App\Events\ShipmentRescheduled;
use App\Events\ShipmentStatusChanged;
use App\Exceptions\DomainRuleException;
use App\Exceptions\ShipmentRuleException;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OrderWorkflow;
use App\Services\ShipmentService;
use App\Services\StockService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->stock = app(StockService::class);
    $this->service = app(ShipmentService::class);
    $this->stock->recordIn('50000', today(), null, $this->admin);
    $this->order = Order::factory()->disetujui()->qty('8000')->create();
    $this->vehicle = Vehicle::factory()->capacity('10000')->create();
    $this->driver = Driver::factory()->create();
    $this->schedule = fn (?Order $order = null, ?Vehicle $vehicle = null, ?Driver $driver = null, $date = null) => $this->service->schedule(
        $order ?? $this->order,
        $vehicle ?? $this->vehicle,
        $driver ?? $this->driver,
        $date ?? today()->addDay(),
        $this->admin,
    );
});

describe('schedule (R4)', function () {
    it('schedules an approved order, logs it and moves the order to Dijadwalkan', function () {
        Event::fake([ShipmentStatusChanged::class, OrderStatusChanged::class]);

        $shipment = $this->service->schedule($this->order, $this->vehicle, $this->driver, today()->addDays(2), $this->admin, ' Bawa terpal ');

        expect($shipment->status)->toBe(ShipmentStatus::Dijadwalkan)
            ->and($shipment->code)->toStartWith('KRM-')
            ->and($shipment->scheduled_date->toDateString())->toBe(today()->addDays(2)->toDateString())
            ->and($shipment->notes)->toBe('Bawa terpal')
            ->and($shipment->scheduled_by)->toBe($this->admin->id)
            ->and($this->order->refresh()->status)->toBe(OrderStatus::Dijadwalkan)
            ->and($shipment->statusLogs()->pluck('status')->all())->toBe([ShipmentStatus::Dijadwalkan])
            ->and($shipment->statusLogs()->first()->changed_by)->toBe($this->admin->id);

        Event::assertDispatched(ShipmentStatusChanged::class, fn ($e) => $e->shipment->is($shipment) && $e->from === null && $e->to === ShipmentStatus::Dijadwalkan && $e->by->is($this->admin));
        Event::assertDispatched(OrderStatusChanged::class, fn ($e) => $e->to === OrderStatus::Dijadwalkan);
    });

    it('keeps the qty allocated: available stock does not change when scheduling', function () {
        $before = $this->stock->summary();

        ($this->schedule)();

        expect($this->stock->summary())->toBe($before);
    });

    it('accepts an order that exactly fills the vehicle', function () {
        $order = Order::factory()->disetujui()->qty('10000')->create();

        expect(($this->schedule)($order)->vehicle_id)->toBe($this->vehicle->id);
    });

    it('BB-14 rejects qty above vehicle capacity', function () {
        $small = Vehicle::factory()->capacity('7999.99')->create();

        expect(fn () => ($this->schedule)(null, $small))
            ->toThrow(fn (ShipmentRuleException $e) => expect($e->field)->toBe('vehicle_id')
                ->and($e->getMessage())->toContain('melebihi kapasitas'));

        expect(Shipment::count())->toBe(0)
            ->and($this->order->refresh()->status)->toBe(OrderStatus::Disetujui);
    });

    it('BB-15 rejects a vehicle already on an unfinished delivery', function (string $state) {
        $busy = Shipment::factory()->{$state}()->create(['vehicle_id' => $this->vehicle->id]);

        expect(fn () => ($this->schedule)())
            ->toThrow(fn (ShipmentRuleException $e) => expect($e->field)->toBe('vehicle_id')
                ->and($e->getMessage())->toContain($busy->code));

        expect($this->order->refresh()->status)->toBe(OrderStatus::Disetujui);
    })->with(['dijadwalkan', 'dalamPengiriman']);

    it('BB-15 rejects a driver already on an unfinished delivery', function (string $state) {
        $busy = Shipment::factory()->{$state}()->create(['driver_id' => $this->driver->id]);

        expect(fn () => ($this->schedule)())
            ->toThrow(fn (ShipmentRuleException $e) => expect($e->field)->toBe('driver_id')
                ->and($e->getMessage())->toContain($busy->code));
    })->with(['dijadwalkan', 'dalamPengiriman']);

    it('frees the vehicle and driver once their delivery is Selesai or cancelled', function (string $state) {
        Shipment::factory()->{$state}()->create(['vehicle_id' => $this->vehicle->id, 'driver_id' => $this->driver->id]);

        expect(($this->schedule)()->status)->toBe(ShipmentStatus::Dijadwalkan);
    })->with(['selesai', 'cancelled']);

    it('rejects an inactive vehicle or driver', function () {
        expect(fn () => ($this->schedule)(null, Vehicle::factory()->capacity('20000')->inactive()->create()))
            ->toThrow(ShipmentRuleException::class, 'tidak aktif');
        expect(fn () => ($this->schedule)(null, null, Driver::factory()->inactive()->create()))
            ->toThrow(ShipmentRuleException::class, 'tidak aktif');
    });

    it('rejects a date before today', function () {
        expect(fn () => ($this->schedule)(null, null, null, today()->subDay()))
            ->toThrow(fn (ShipmentRuleException $e) => expect($e->field)->toBe('scheduled_date'));
    });

    it('only schedules a Disetujui order', function (string $state) {
        $order = Order::factory()->{$state}()->qty('5000')->create();

        expect(fn () => ($this->schedule)($order))->toThrow(DomainRuleException::class, 'tidak dapat dijadwalkan');
        expect(Shipment::where('order_id', $order->id)->count())->toBe(0);
    })->with(['menungguPenawaran', 'ditawarkan', 'ditolakPembeli', 'dibatalkan', 'selesai']);

    it('refuses a second schedule for the same order (re-checked under the lock)', function () {
        $first = ($this->schedule)();
        $other = [Vehicle::factory()->capacity('20000')->create(), Driver::factory()->create()];

        // The order is now Dijadwalkan, so the status check refuses it ...
        expect(fn () => ($this->schedule)($this->order, ...$other))->toThrow(DomainRuleException::class);

        // ... and even with the status forced back, the active-shipment check does.
        $this->order->refresh()->forceFill(['status' => OrderStatus::Disetujui])->save();
        expect(fn () => ($this->schedule)($this->order, ...$other))->toThrow(DomainRuleException::class, $first->code);
    });

    it('backs one active shipment per order with a unique index', function () {
        ($this->schedule)();

        expect(fn () => Shipment::factory()->create(['order_id' => $this->order->id]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('schedules an approved order again after its earlier shipment was cancelled', function () {
        // The unique index holds order_id only while cancelled_at is null.
        $old = Shipment::factory()->cancelled()->create(['order_id' => $this->order->id, 'vehicle_id' => $this->vehicle->id]);

        $new = ($this->schedule)();

        expect($new->id)->not->toBe($old->id)
            ->and($this->order->refresh()->shipment->is($new))->toBeTrue()
            ->and($this->order->shipments()->count())->toBe(2);
    });

    it('rolls everything back when the order move fails', function () {
        $workflow = Mockery::mock(OrderWorkflow::class);
        $workflow->shouldReceive('markScheduled')->andThrow(new DomainRuleException('gagal'));
        $service = new ShipmentService($workflow, $this->stock);

        expect(fn () => $service->schedule($this->order, $this->vehicle, $this->driver, today(), $this->admin))->toThrow(DomainRuleException::class);
        expect(Shipment::count())->toBe(0)->and(ShipmentStatusLog::count())->toBe(0);
    });
});

describe('reschedule', function () {
    it('cancels the scheduled row and creates a new one; the order stays Dijadwalkan', function () {
        Event::fake([ShipmentRescheduled::class]);
        $old = ($this->schedule)();
        $truck = Vehicle::factory()->capacity('9000')->create();

        $new = $this->service->reschedule($old, $truck, $this->driver, today()->addDays(3), $this->admin, 'Truk lama rusak');

        expect($old->refresh()->isCancelled())->toBeTrue()
            ->and($new->code)->not->toBe($old->code)
            ->and($new->vehicle_id)->toBe($truck->id)
            ->and($new->driver_id)->toBe($this->driver->id) // the same driver may stay
            ->and($new->statusLogs()->first()->note)->toBe("Jadwal ulang dari {$old->code}.")
            ->and($this->order->refresh()->status)->toBe(OrderStatus::Dijadwalkan)
            ->and($this->order->shipment->is($new))->toBeTrue()
            ->and(Shipment::active()->where('order_id', $this->order->id)->count())->toBe(1);

        Event::assertDispatched(ShipmentRescheduled::class, fn ($e) => $e->previous->is($old) && $e->shipment->is($new));
    });

    it('keeps the old schedule when the new vehicle is too small', function () {
        $old = ($this->schedule)();

        expect(fn () => $this->service->reschedule($old, Vehicle::factory()->capacity('1000')->create(), $this->driver, today(), $this->admin))
            ->toThrow(ShipmentRuleException::class, 'melebihi kapasitas');

        expect($old->refresh()->isCancelled())->toBeFalse()->and(Shipment::count())->toBe(1);
    });

    it('refuses once the shipment has left', function () {
        $shipment = ($this->schedule)();
        $this->service->dispatch($shipment, $this->admin);

        expect(fn () => $this->service->reschedule($shipment, $this->vehicle, $this->driver, today(), $this->admin))
            ->toThrow(DomainRuleException::class, 'tidak dapat diubah lagi');
    });
});

describe('dispatch (R5)', function () {
    it('BB-16 writes the stock-out, departed_at and Dalam pengiriman together', function () {
        $shipment = ($this->schedule)();
        $before = $this->stock->summary();
        Event::fake([ShipmentStatusChanged::class]);

        $this->service->dispatch($shipment, $this->admin, 'Berangkat pagi');

        $out = StockMovement::where('shipment_id', $shipment->id)->sole();
        $after = $this->stock->summary();

        expect($shipment->status)->toBe(ShipmentStatus::DalamPengiriman)
            ->and($shipment->departed_at)->not->toBeNull()
            ->and($out->type)->toBe(StockMovementType::Out)
            ->and($out->qty_kg)->toBe('8000.00')
            ->and($out->recorded_by)->toBe($this->admin->id)
            ->and($this->order->refresh()->status)->toBe(OrderStatus::DalamPengiriman)
            // On hand goes down by the qty; available does not move, it was allocated.
            ->and($after['on_hand'])->toBe(bcsub($before['on_hand'], '8000', 2))
            ->and($after['allocated'])->toBe(bcsub($before['allocated'], '8000', 2))
            ->and($after['available'])->toBe($before['available'])
            ->and($shipment->statusLogs()->pluck('status')->all())->toBe([ShipmentStatus::Dijadwalkan, ShipmentStatus::DalamPengiriman])
            ->and($shipment->statusLogs()->get()->last()->note)->toBe('Berangkat pagi');

        Event::assertDispatched(ShipmentStatusChanged::class, fn ($e) => $e->from === ShipmentStatus::Dijadwalkan && $e->to === ShipmentStatus::DalamPengiriman);
    });

    it('is idempotent: a double click writes one stock-out and one log', function () {
        $shipment = ($this->schedule)();
        Event::fake([ShipmentStatusChanged::class]);

        $this->service->dispatch($shipment, $this->admin);
        $this->service->dispatch(Shipment::find($shipment->id), $this->admin);
        $this->service->advance(Shipment::find($shipment->id), ShipmentStatus::DalamPengiriman, $this->admin);

        expect(StockMovement::where('shipment_id', $shipment->id)->count())->toBe(1)
            ->and(ShipmentStatusLog::where('shipment_id', $shipment->id)->where('status', ShipmentStatus::DalamPengiriman)->count())->toBe(1)
            ->and($this->stock->onHand())->toBe('42000.00');

        Event::assertDispatchedTimes(ShipmentStatusChanged::class, 1);
    });

    it('rolls back the stock-out when the order cannot move', function () {
        $shipment = ($this->schedule)();
        $this->order->refresh()->forceFill(['status' => OrderStatus::Disetujui])->save(); // out of step on purpose

        expect(fn () => $this->service->dispatch($shipment, $this->admin))->toThrow(DomainRuleException::class);

        expect(StockMovement::where('shipment_id', $shipment->id)->exists())->toBeFalse()
            ->and($shipment->refresh()->status)->toBe(ShipmentStatus::Dijadwalkan)
            ->and($shipment->departed_at)->toBeNull()
            ->and(ShipmentStatusLog::where('status', ShipmentStatus::DalamPengiriman)->exists())->toBeFalse();
    });

    it('refuses a shipment whose order was cancelled', function () {
        $shipment = ($this->schedule)();
        app(OrderWorkflow::class)->cancelByAdmin($this->order, $this->admin, 'Batal');

        expect(fn () => $this->service->dispatch($shipment->refresh(), $this->admin))->toThrow(DomainRuleException::class, 'sudah dibatalkan');
        expect(StockMovement::where('shipment_id', $shipment->id)->exists())->toBeFalse();
    });
});

describe('complete', function () {
    it('sets delivered_at, the order to Selesai with completed_at, and logs it', function () {
        $shipment = ($this->schedule)();
        $this->service->dispatch($shipment, $this->admin);
        Event::fake([ShipmentStatusChanged::class]);

        $this->service->complete($shipment, $this->admin);

        expect($shipment->status)->toBe(ShipmentStatus::Selesai)
            ->and($shipment->delivered_at)->not->toBeNull()
            ->and($this->order->refresh()->status)->toBe(OrderStatus::Selesai)
            ->and($this->order->completed_at)->not->toBeNull()
            ->and($shipment->statusLogs()->pluck('status')->all())->toBe(ShipmentStatus::cases())
            ->and(Vehicle::available()->whereKey($this->vehicle->id)->exists())->toBeTrue();

        Event::assertDispatched(ShipmentStatusChanged::class, fn ($e) => $e->to === ShipmentStatus::Selesai);
    });
});

describe('BB-17 only one step forward', function () {
    it('BB-17 refuses to skip Dalam pengiriman', function () {
        $shipment = ($this->schedule)();

        expect(fn () => $this->service->complete($shipment, $this->admin))->toThrow(DomainRuleException::class, 'tidak dapat diubah dari "Dijadwalkan" ke "Selesai"');
        expect($shipment->refresh()->status)->toBe(ShipmentStatus::Dijadwalkan)
            ->and($this->order->refresh()->status)->toBe(OrderStatus::Dijadwalkan);
    });

    it('BB-17 refuses to go back', function (ShipmentStatus $to) {
        $shipment = ($this->schedule)();
        $this->service->dispatch($shipment, $this->admin);
        $this->service->complete($shipment, $this->admin);

        expect(fn () => $this->service->advance($shipment, $to, $this->admin))->toThrow(DomainRuleException::class);
        expect($shipment->refresh()->status)->toBe(ShipmentStatus::Selesai)
            ->and(StockMovement::where('shipment_id', $shipment->id)->count())->toBe(1);
    })->with([ShipmentStatus::Dijadwalkan, ShipmentStatus::DalamPengiriman]);

    it('BB-17 refuses Dalam pengiriman → Dijadwalkan', function () {
        $shipment = ($this->schedule)();
        $this->service->dispatch($shipment, $this->admin);

        expect(fn () => $this->service->advance($shipment, ShipmentStatus::Dijadwalkan, $this->admin))->toThrow(DomainRuleException::class);
    });

    it('rolls back when the order is out of step (the skip is caught by OrderWorkflow too)', function () {
        $shipment = ($this->schedule)();
        $this->service->dispatch($shipment, $this->admin);
        $this->order->refresh()->forceFill(['status' => OrderStatus::Dijadwalkan])->save();

        expect(fn () => $this->service->complete($shipment, $this->admin))->toThrow(DomainRuleException::class);
        expect($shipment->refresh()->status)->toBe(ShipmentStatus::DalamPengiriman)->and($shipment->delivered_at)->toBeNull();
    });
});

it('never writes orders.status itself', function () {
    $source = file_get_contents(app_path('Services/ShipmentService.php'));

    expect($source)->not->toContain("'status' => OrderStatus")
        ->and($source)->not->toContain('orders.status =');
});
