<?php

use App\Exceptions\DomainRuleException;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\ShipmentRescheduled;
use App\Notifications\ShipmentStatusChanged;
use App\Services\OrderWorkflow;
use App\Services\ShipmentService;
use App\Services\StockService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->otherAdmin = User::factory()->admin()->create();
    app(StockService::class)->recordIn('50000', today(), null, $this->admin);
    $this->customer = Customer::factory()->withUser()->create();
    $this->buyer = $this->customer->user;
    $this->bystander = Customer::factory()->withUser()->create()->user;
    $this->order = Order::factory()->for($this->customer)->disetujui()->qty('8000')->create();
    $this->vehicle = Vehicle::factory()->capacity('10000')->create(['plate_number' => 'DK 7777 ZZ', 'type' => 'Truk engkel']);
    $this->driver = Driver::factory()->create(['name' => 'Ketut Sopir', 'phone' => '081234567890']);
    $this->service = app(ShipmentService::class);
    $this->schedule = fn () => $this->service->schedule($this->order, $this->vehicle, $this->driver, today()->addDay(), $this->admin);
    $this->everyone = fn () => [$this->admin, $this->otherAdmin, $this->buyer, $this->bystander];
});

describe('buyer order page (B-06)', function () {
    it('shows no delivery card before the order is scheduled', function () {
        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertOk()->assertDontSee('Status pengiriman');
    });

    it('shows the timeline with the plate and the driver once scheduled', function () {
        $shipment = ($this->schedule)();

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertOk()
            ->assertSeeText('Status pengiriman '.$shipment->code)
            ->assertSeeInOrder(['Dijadwalkan', 'Dalam pengiriman', 'Selesai'])
            ->assertSee('DK 7777 ZZ')
            ->assertSee('Ketut Sopir')
            ->assertSee('href="tel:081234567890"', false)
            ->assertSee('kirim '.tanggal(today()->addDay()));
    });

    it('BB-16 shows the buyer the new status after dispatch, with the departure time', function () {
        $this->travelTo(now()->setTime(6, 30));
        $shipment = ($this->schedule)();
        $this->service->dispatch($shipment, $this->admin);

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertSee('<span class="chip-active">Dalam pengiriman</span>', false)
            ->assertSee(waktu($shipment->refresh()->departed_at).' · DK 7777 ZZ')
            ->assertSee('aria-current="step"', false);
    });

    it('shows every step done after delivery', function () {
        $shipment = ($this->schedule)();
        $this->service->dispatch($shipment, $this->admin);
        $this->service->complete($shipment, $this->admin);

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertSee(waktu($shipment->refresh()->delivered_at))
            ->assertDontSee('aria-current="step"', false);
    });

    it('hides a shipment cancelled with its order', function () {
        ($this->schedule)();
        app(OrderWorkflow::class)->cancelByAdmin($this->order, $this->admin, 'Stok rusak');

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertOk()->assertDontSee('Status pengiriman');
    });

    it('shows only the new shipment after a reschedule', function () {
        $old = ($this->schedule)();
        $new = $this->service->reschedule($old, Vehicle::factory()->capacity('9000')->create(), $this->driver, today()->addDays(2), $this->admin);

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertSeeText('Status pengiriman '.$new->code)->assertDontSee($old->code);
    });

    it('keeps another buyer out of the order and its tracking', function () {
        ($this->schedule)();

        $this->actingAs($this->bystander)->get(route('buyer.orders.show', $this->order))->assertForbidden();
    });
});

describe('notifications (B-08)', function () {
    it('tells only the buyer about each status', function () {
        Notification::fake();

        $shipment = ($this->schedule)();
        assertOnlyNotified(ShipmentStatusChanged::class, [$this->buyer], ($this->everyone)());
        Notification::assertSentTo($this->buyer, ShipmentStatusChanged::class, function (ShipmentStatusChanged $n) use ($shipment) {
            $data = $n->toArray($this->buyer);

            return $data['title'] === "Pesanan {$this->order->code} dijadwalkan dikirim"
                && str_contains($data['body'], $shipment->code.' dijadwalkan '.tanggal($shipment->scheduled_date).' dengan DK 7777 ZZ (Ketut Sopir)')
                && $data['route'] === 'buyer.orders.show'
                && $data['order_id'] === $this->order->id;
        });

        $this->service->dispatch($shipment, $this->admin);
        $this->service->complete($shipment, $this->admin);

        Notification::assertSentToTimes($this->buyer, ShipmentStatusChanged::class, 3);
        Notification::assertSentTo($this->buyer, ShipmentStatusChanged::class, fn ($n) => str_contains($n->toArray($this->buyer)['body'], 'Pengemudi: Ketut Sopir, 081234567890'));
        Notification::assertSentTo($this->buyer, ShipmentStatusChanged::class, fn ($n) => $n->toArray($this->buyer)['title'] === "Pesanan {$this->order->code} sudah diterima");
        Notification::assertNotSentTo([$this->admin, $this->otherAdmin, $this->bystander], ShipmentStatusChanged::class);
    });

    it('does not notify again on a repeated dispatch', function () {
        $shipment = ($this->schedule)();
        Notification::fake();

        $this->service->dispatch($shipment, $this->admin);
        $this->service->dispatch($shipment, $this->admin);

        Notification::assertSentToTimes($this->buyer, ShipmentStatusChanged::class, 1);
    });

    it('tells the buyer about a reschedule', function () {
        $old = ($this->schedule)();
        Notification::fake();

        $new = $this->service->reschedule($old, $this->vehicle, $this->driver, today()->addDays(3), $this->admin);

        assertOnlyNotified(ShipmentRescheduled::class, [$this->buyer], ($this->everyone)());
        Notification::assertSentTo($this->buyer, ShipmentRescheduled::class, fn ($n) => str_contains($n->toArray($this->buyer)['body'], "Sekarang {$new->code}"));
    });

    it('sends nothing when the customer has no buyer account, or when nothing commits', function () {
        $order = Order::factory()->for(Customer::factory()->create(['user_id' => null]))->disetujui()->qty('1000')->create();
        Notification::fake();

        $this->service->schedule($order, $this->vehicle, $this->driver, today(), $this->admin);
        expect(fn () => $this->service->schedule($this->order, $this->vehicle, $this->driver, today(), $this->admin))->toThrow(DomainRuleException::class);

        Notification::assertNothingSent();
    });

    it('writes a database notification the bell can show', function () {
        ($this->schedule)();

        expect($this->buyer->unreadNotifications()->count())->toBe(1)
            ->and($this->buyer->unreadNotifications()->first()->data['icon'])->toBe('truck');
    });
});
