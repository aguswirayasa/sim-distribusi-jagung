<?php

use App\Models\Customer;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OrderWorkflow;
use App\Services\PaymentService;
use App\Services\ShipmentService;
use App\Services\StockService;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Admin Contoh']);
    $this->buyer = Customer::factory()->withUser()->create();
    app(StockService::class)->recordIn('50000', today(), null, $this->admin);
    $this->workflow = app(OrderWorkflow::class);
    $this->shipments = app(ShipmentService::class);

    $this->order = $this->workflow->submit($this->buyer, ['qty_kg' => '5000', 'destination_regency' => 'Bangli', 'destination_address' => 'Jl. Contoh'], $this->buyer->user);
});

/** @return list<array{string, string, ?int}> [event, log_name, causer_id] */
function loggedEvents(): array
{
    return Activity::orderBy('id')->get()->map(fn (Activity $a) => [$a->event, $a->log_name, $a->causer_id])->all();
}

it('A-14 logs each service action once, with the actor and the order', function () {
    $offer = $this->workflow->sendOffer($this->order, '5200', $this->admin);
    $this->workflow->accept($offer, $this->buyer->user);
    $shipment = $this->shipments->schedule($this->order->refresh(), Vehicle::factory()->capacity('10000')->create(), Driver::factory()->create(), today(), $this->admin);
    $this->shipments->dispatch($shipment, $this->admin);
    $this->shipments->dispatch($shipment->refresh(), $this->admin); // idempotent: no second entry
    $this->shipments->complete($shipment->refresh(), $this->admin);
    $payment = app(PaymentService::class)->record($this->order->refresh(), '10000000', today(), 'Bank Contoh', 'TRF-1', $this->admin);
    app(PaymentService::class)->delete($payment, $this->admin);

    $buyer = $this->buyer->user->id;
    $admin = $this->admin->id;

    expect(loggedEvents())->toBe([
        ['order.submitted', 'pesanan', $buyer],
        ['offer.sent', 'pesanan', $admin],
        ['offer.accepted', 'pesanan', $buyer],
        ['shipment.scheduled', 'pengiriman', $admin],
        ['shipment.dispatched', 'pengiriman', $admin],
        ['shipment.completed', 'pengiriman', $admin],
        ['payment.recorded', 'pembayaran', $admin],
        ['payment.deleted', 'pembayaran', $admin],
    ]);

    expect(Activity::pluck('subject_id')->unique()->all())->toBe([$this->order->id])
        ->and(Activity::where('event', 'offer.sent')->value('description'))->toBe("Penawaran Rp 5.200/kg dikirim untuk {$this->order->code}, total Rp 26.000.000, berlaku hingga ".tanggal(today()->addDays(2)).'.')
        ->and(Activity::where('event', 'shipment.dispatched')->value('description'))->toBe("Pengiriman {$shipment->code} berangkat; stok keluar 5.000 kg.")
        ->and(Activity::where('event', 'payment.recorded')->first()->properties['amount'])->toBe('10000000.00');
});

it('logs rejections, expiry, reschedules and cancellations', function () {
    $offer = $this->workflow->sendOffer($this->order, '5200', $this->admin);
    $this->workflow->reject($offer, $this->buyer->user, 'Terlalu mahal');
    $offer = $this->workflow->sendOffer($this->order->refresh(), '5000', $this->admin, today());
    $this->travel(2)->days();
    $this->workflow->expireOffers();
    $offer = $this->workflow->sendOffer($this->order->refresh(), '5000', $this->admin);
    $this->workflow->accept($offer, $this->buyer->user);
    $shipment = $this->shipments->schedule($this->order->refresh(), Vehicle::factory()->create(), Driver::factory()->create(), today(), $this->admin);
    $this->shipments->reschedule($shipment, Vehicle::factory()->create(), Driver::factory()->create(), today()->addDay(), $this->admin);
    $this->workflow->cancelByAdmin($this->order->refresh(), $this->admin, 'Truk rusak');

    expect(array_column(loggedEvents(), 0))->toBe([
        'order.submitted', 'offer.sent', 'offer.rejected', 'offer.sent', 'offer.expired',
        'offer.sent', 'offer.accepted', 'shipment.scheduled', 'shipment.rescheduled', 'order.cancelled',
    ])
        ->and(Activity::where('event', 'offer.rejected')->value('description'))->toEndWith('Alasan: Terlalu mahal')
        ->and(Activity::where('event', 'offer.expired')->value('causer_id'))->toBeNull()
        ->and(Activity::where('event', 'order.cancelled')->value('description'))->toBe("Pesanan {$this->order->code} dibatalkan oleh admin.");
});

describe('page', function () {
    beforeEach(function () {
        $offer = $this->workflow->sendOffer($this->order, '5200', $this->admin);
        $this->workflow->accept($offer, $this->buyer->user);
        $this->other = $this->workflow->submit($this->buyer, ['qty_kg' => '1000', 'destination_regency' => 'Tabanan', 'destination_address' => 'Jl. Lain'], $this->buyer->user);
    });

    it('redirects a guest, refuses a buyer and shows the log to an admin', function () {
        $this->get(route('admin.activity.index'))->assertRedirect(route('login'));
        $this->actingAs($this->buyer->user)->get(route('admin.activity.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.activity.index'))
            ->assertOk()
            ->assertSeeInOrder(["Pesanan {$this->other->code} dibuat", "Penawaran untuk {$this->order->code} disetujui", 'Penawaran Rp 5.200/kg dikirim', "Pesanan {$this->order->code} dibuat"])
            ->assertSee('Admin Contoh')
            ->assertSee(route('admin.orders.show', $this->order), false);
    });

    it('filters by category, actor, order code and date', function (callable $query, array $see, array $dontSee) {
        $this->actingAs($this->admin)->get(route('admin.activity.index', $query($this)))
            ->assertOk()
            ->assertViewHas('filterInvalid', false)
            ->assertSee($see)
            ->assertDontSee($dontSee);
    })->with([
        'category' => [fn ($t) => ['kategori' => 'pesanan', 'oleh' => $t->admin->id], ['Penawaran Rp 5.200/kg dikirim'], ['dibuat:']],
        'order code' => [fn ($t) => ['pesanan' => strtolower($t->other->code)], ['dibuat: 1.000 kg'], ['Penawaran Rp 5.200/kg']],
        'date' => [fn ($t) => ['dari' => today()->addDay()->toDateString()], ['Tidak ada aktivitas yang cocok'], ['Penawaran Rp 5.200/kg', 'Belum ada aktivitas']],
    ]);

    it('ignores an invalid filter with a notice', function () {
        $this->actingAs($this->admin)->get(route('admin.activity.index', ['kategori' => 'apa-saja']))
            ->assertOk()
            ->assertViewHas('filterInvalid', true)
            ->assertSee('Sebagian filter tidak valid');
    });
});
