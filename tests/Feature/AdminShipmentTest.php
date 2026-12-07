<?php

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ShipmentService;
use App\Services\StockService;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    app(StockService::class)->recordIn('50000', today(), null, $this->admin);
    $this->customer = Customer::factory()->withUser()->create(['name' => 'Komang Uji']);
    $this->order = Order::factory()->for($this->customer)->disetujui()->qty('8000')->create();
    $this->vehicle = Vehicle::factory()->capacity('10000')->create(['plate_number' => 'DK 1000 AA', 'type' => 'Truk engkel']);
    $this->driver = Driver::factory()->create(['name' => 'Wayan Sopir']);
    $this->schedule = fn (?Order $order = null) => app(ShipmentService::class)
        ->schedule($order ?? $this->order, $this->vehicle, $this->driver, today()->addDay(), $this->admin);
});

describe('access', function () {
    it('redirects a guest to login', function () {
        $shipment = ($this->schedule)();

        $this->get(route('admin.shipments.index'))->assertRedirect(route('login'));
        $this->get(route('admin.shipments.create', ['order' => $this->order->id]))->assertRedirect(route('login'));
        $this->get(route('admin.shipments.show', $shipment))->assertRedirect(route('login'));
        $this->get(route('admin.shipments.edit', $shipment))->assertRedirect(route('login'));
        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'dalam_pengiriman'])->assertRedirect(route('login'));
    });

    it('returns 403 to a buyer, even for their own order', function () {
        $shipment = ($this->schedule)();
        $this->actingAs($this->customer->user);

        $this->get(route('admin.shipments.index'))->assertForbidden();
        $this->get(route('admin.shipments.create', ['order' => $this->order->id]))->assertForbidden();
        $this->get(route('admin.shipments.show', $shipment))->assertForbidden();
        $this->get(route('admin.shipments.edit', $shipment))->assertForbidden();
        $this->post(route('admin.shipments.store'), ['order_id' => $this->order->id])->assertForbidden();
        $this->put(route('admin.shipments.update', $shipment), [])->assertForbidden();
        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'dalam_pengiriman'])->assertForbidden();

        expect($shipment->refresh()->status)->toBe(ShipmentStatus::Dijadwalkan);
    });

    it('shows every page to an admin', function () {
        $shipment = ($this->schedule)();
        $other = Order::factory()->disetujui()->qty('5000')->create();
        $this->actingAs($this->admin);

        $this->get(route('admin.shipments.index'))->assertOk()->assertSee($shipment->code);
        $this->get(route('admin.shipments.create', ['order' => $other->id]))->assertOk()->assertSee('Jadwalkan pengiriman');
        $this->get(route('admin.shipments.show', $shipment))->assertOk()->assertSeeText('Status pengiriman '.$shipment->code);
        $this->get(route('admin.shipments.edit', $shipment))->assertOk()->assertSee('Ubah jadwal pengiriman');
    });

    it('shows the Pengiriman menu item', function () {
        $this->actingAs($this->admin)->get(route('admin.shipments.index'))
            ->assertSee('href="'.route('admin.shipments.index').'"', false);
    });
});

describe('index', function () {
    it('lists accepted orders that still need a schedule', function () {
        $this->actingAs($this->admin)->get(route('admin.shipments.index'))
            ->assertSee('Siap dijadwalkan')
            ->assertSee($this->order->code)
            ->assertSee(route('admin.shipments.create', ['order' => $this->order->id]), false);
    });

    it('filters by status tab and date, and never lists cancelled shipments', function () {
        $scheduled = ($this->schedule)();
        $onRoad = Shipment::factory()->dalamPengiriman()->create(['scheduled_date' => today()->subDays(3)]);
        $done = Shipment::factory()->selesai()->create();
        $cancelled = Shipment::factory()->cancelled()->create();
        $this->actingAs($this->admin);

        $this->get(route('admin.shipments.index'))
            ->assertSee($scheduled->code)->assertSee($onRoad->code)->assertDontSee($done->code)->assertDontSee($cancelled->code);
        $this->get(route('admin.shipments.index', ['status' => 'dalam_pengiriman']))
            ->assertSee($onRoad->code)->assertDontSee($scheduled->code);
        $this->get(route('admin.shipments.index', ['status' => 'selesai']))
            ->assertSee($done->code)->assertDontSee($onRoad->code);
        $this->get(route('admin.shipments.index', ['status' => 'semua']))
            ->assertSee($done->code)->assertSee($scheduled->code)->assertDontSee($cancelled->code);
        $this->get(route('admin.shipments.index', ['dari' => today()->toDateString()]))
            ->assertSee($scheduled->code)->assertDontSee($onRoad->code);
    });

    it('drops an invalid filter with a notice', function () {
        $this->actingAs($this->admin)->get(route('admin.shipments.index', ['status' => 'hilang', 'dari' => 'kemarin']))
            ->assertOk()->assertSee('Sebagian filter tidak valid');
    });
});

describe('schedule form', function () {
    it('lists only free, active vehicles and drivers, with capacity; too-small ones are disabled', function () {
        $busy = Shipment::factory()->dijadwalkan()->create();
        Vehicle::factory()->inactive()->create(['plate_number' => 'DK 9 OFF']);
        Vehicle::factory()->capacity('2000')->create(['plate_number' => 'DK 2 KCL']);

        $response = $this->actingAs($this->admin)->get(route('admin.shipments.create', ['order' => $this->order->id]));

        $response->assertOk()
            ->assertSee('DK 1000 AA · Truk engkel · kapasitas 10.000 kg')
            ->assertSee('DK 2 KCL')
            ->assertSee('(tidak muat)')
            ->assertDontSee('DK 9 OFF')
            ->assertDontSee($busy->vehicle->plate_number)
            ->assertDontSee($busy->driver->name)
            ->assertSee('Wayan Sopir');
        expect($response->getContent())->toMatch('/<option value="\d+"\s+disabled>\s*DK 2 KCL/');
    });

    it('sends a missing or unschedulable order back with a message', function () {
        $this->actingAs($this->admin);

        $this->get(route('admin.shipments.create'))->assertRedirect(route('admin.shipments.index'))->assertSessionHas('error');

        $offered = Order::factory()->ditawarkan()->create();
        $this->get(route('admin.shipments.create', ['order' => $offered->id]))
            ->assertRedirect(route('admin.orders.show', $offered))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak dapat dijadwalkan'));
    });

    it('schedules and opens the shipment', function () {
        $response = $this->actingAs($this->admin)->post(route('admin.shipments.store'), [
            'order_id' => $this->order->id,
            'vehicle_id' => $this->vehicle->id,
            'driver_id' => $this->driver->id,
            'scheduled_date' => today()->addDays(2)->toDateString(),
            'notes' => 'Bongkar di gudang belakang',
        ]);

        $shipment = Shipment::sole();
        $response->assertRedirect(route('admin.shipments.show', $shipment))->assertSessionHas('success');
        expect($this->order->refresh()->status)->toBe(OrderStatus::Dijadwalkan)
            ->and($shipment->notes)->toBe('Bongkar di gudang belakang');
    });

    it('BB-14 shows a validation error when the qty is above the vehicle capacity', function () {
        $small = Vehicle::factory()->capacity('5000')->create();

        $this->actingAs($this->admin)
            ->from(route('admin.shipments.create', ['order' => $this->order->id]))
            ->post(route('admin.shipments.store'), [
                'order_id' => $this->order->id, 'vehicle_id' => $small->id, 'driver_id' => $this->driver->id,
                'scheduled_date' => today()->toDateString(),
            ])
            ->assertRedirect(route('admin.shipments.create', ['order' => $this->order->id]))
            ->assertSessionHasErrors(['vehicle_id' => 'Jumlah pesanan 8.000 kg melebihi kapasitas kendaraan '.$small->plate_number.' (5.000 kg). Pilih kendaraan yang lebih besar.']);

        expect(Shipment::count())->toBe(0);
    });

    it('BB-15 shows a validation error when the vehicle or driver is busy', function () {
        $busy = Shipment::factory()->dalamPengiriman()->create(['driver_id' => $this->driver->id]);

        $this->actingAs($this->admin)->post(route('admin.shipments.store'), [
            'order_id' => $this->order->id, 'vehicle_id' => $this->vehicle->id, 'driver_id' => $this->driver->id,
            'scheduled_date' => today()->toDateString(),
        ])->assertSessionHasErrors(['driver_id' => "Pengemudi Wayan Sopir sedang bertugas pada pengiriman {$busy->code} yang belum selesai."]);
    });

    it('validates the form fields', function () {
        $this->actingAs($this->admin)->post(route('admin.shipments.store'), [
            'order_id' => $this->order->id, 'scheduled_date' => today()->subDay()->toDateString(),
        ])->assertSessionHasErrors(['vehicle_id', 'driver_id', 'scheduled_date']);
    });

    it('flashes, not 500s, when the order can no longer be scheduled', function () {
        ($this->schedule)();

        $this->actingAs($this->admin)->post(route('admin.shipments.store'), [
            'order_id' => $this->order->id, 'vehicle_id' => Vehicle::factory()->capacity('9000')->create()->id,
            'driver_id' => Driver::factory()->create()->id, 'scheduled_date' => today()->toDateString(),
        ])->assertRedirect(route('admin.orders.show', $this->order))->assertSessionHas('error');
    });
});

describe('status', function () {
    it('moves Dijadwalkan → Dalam pengiriman → Selesai through the button', function () {
        $shipment = ($this->schedule)();
        $this->actingAs($this->admin);

        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'dalam_pengiriman', 'note' => 'Jalan 05.30'])
            ->assertRedirect(route('admin.shipments.show', $shipment))
            ->assertSessionHas('success', "Pengiriman {$shipment->code} berangkat. Stok keluar 8.000 kg dicatat.");
        expect($shipment->refresh()->status)->toBe(ShipmentStatus::DalamPengiriman)
            ->and($this->order->refresh()->status)->toBe(OrderStatus::DalamPengiriman);

        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'selesai'])
            ->assertSessionHas('success', "Pengiriman {$shipment->code} selesai. Pesanan {$this->order->code} selesai.");
        expect($shipment->refresh()->status)->toBe(ShipmentStatus::Selesai)
            ->and($this->order->refresh()->status)->toBe(OrderStatus::Selesai);
    });

    it('writes one stock-out when the dispatch is posted twice', function () {
        $shipment = ($this->schedule)();
        $this->actingAs($this->admin);

        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'dalam_pengiriman']);
        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'dalam_pengiriman'])->assertSessionHas('success');

        expect(StockMovement::where('shipment_id', $shipment->id)->count())->toBe(1)
            ->and($shipment->refresh()->status)->toBe(ShipmentStatus::DalamPengiriman);
    });

    it('BB-17 flashes an error for a skip or a step back', function () {
        $shipment = ($this->schedule)();
        $this->actingAs($this->admin);

        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'selesai'])
            ->assertRedirect(route('admin.shipments.show', $shipment))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak dapat diubah dari "Dijadwalkan" ke "Selesai"'));
        expect($shipment->refresh()->status)->toBe(ShipmentStatus::Dijadwalkan);

        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'dalam_pengiriman']);
        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'dijadwalkan'])->assertSessionHas('error');
        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'hilang'])->assertSessionHasErrors('to');
        expect($shipment->refresh()->status)->toBe(ShipmentStatus::DalamPengiriman);
    });

    it('shows the next-status button and modal only while there is a next step', function () {
        $shipment = ($this->schedule)();
        $this->actingAs($this->admin);

        $this->get(route('admin.shipments.show', $shipment))
            ->assertSee('Catat berangkat')->assertSee('Ya, catat berangkat')
            ->assertSee('name="to" value="dalam_pengiriman"', false)
            ->assertSee('Ubah jadwal');

        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'dalam_pengiriman']);
        $this->get(route('admin.shipments.show', $shipment))
            ->assertSee('Ya, catat diterima')->assertSee('name="to" value="selesai"', false)->assertDontSee('Ubah jadwal');

        $this->post(route('admin.shipments.status.update', $shipment), ['to' => 'selesai']);
        $this->get(route('admin.shipments.show', $shipment))
            ->assertDontSee('next-status-form')
            ->assertDontSee('aria-current="step"', false); // Selesai: every step is done
    });
});

describe('reschedule', function () {
    it('replaces the shipment and keeps the order Dijadwalkan', function () {
        $old = ($this->schedule)();
        $truck = Vehicle::factory()->capacity('12000')->create();

        $response = $this->actingAs($this->admin)->put(route('admin.shipments.update', $old), [
            'vehicle_id' => $truck->id, 'driver_id' => $this->driver->id, 'scheduled_date' => today()->addDays(4)->toDateString(),
        ]);

        $new = Shipment::latest('id')->first();
        $response->assertRedirect(route('admin.shipments.show', $new))->assertSessionHas('success');
        expect($old->refresh()->isCancelled())->toBeTrue()
            ->and($new->vehicle_id)->toBe($truck->id)
            ->and($this->order->refresh()->status)->toBe(OrderStatus::Dijadwalkan);

        $this->get(route('admin.shipments.show', $old))->assertSee('dibatalkan')->assertSee($new->code)->assertDontSee('Catat berangkat');
        $this->get(route('admin.shipments.index'))->assertSee($new->code)->assertDontSee($old->code);
        $this->get(route('admin.orders.show', $this->order))->assertSee($old->code)->assertSee($new->code)->assertSee('Dibatalkan');
    });

    it('offers the current vehicle and driver on the reschedule form', function () {
        $shipment = ($this->schedule)();

        $this->actingAs($this->admin)->get(route('admin.shipments.edit', $shipment))
            ->assertSee('DK 1000 AA')->assertSee('Wayan Sopir');
    });

    it('refuses once the shipment has left', function () {
        $shipment = ($this->schedule)();
        app(ShipmentService::class)->dispatch($shipment, $this->admin);
        $this->actingAs($this->admin);

        $this->get(route('admin.shipments.edit', $shipment))->assertRedirect(route('admin.shipments.show', $shipment))->assertSessionHas('error');
        $this->put(route('admin.shipments.update', $shipment), [
            'vehicle_id' => $this->vehicle->id, 'driver_id' => $this->driver->id, 'scheduled_date' => today()->toDateString(),
        ])->assertRedirect(route('admin.shipments.show', $shipment))->assertSessionHas('error');
    });
});

describe('order page', function () {
    it('links "Jadwalkan" to the schedule form with the order id', function () {
        $this->actingAs($this->admin)->get(route('admin.orders.show', $this->order))
            ->assertSee(route('admin.shipments.create', ['order' => $this->order->id]), false);
    });
});
