<?php

use App\Exceptions\DomainRuleException;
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
        ['stock.recorded', 'persediaan', $admin], // the stock-in in beforeEach (T6.6)
        ['order.submitted', 'pesanan', $buyer],
        ['offer.sent', 'pesanan', $admin],
        ['offer.accepted', 'pesanan', $buyer],
        ['shipment.scheduled', 'pengiriman', $admin],
        ['shipment.dispatched', 'pengiriman', $admin],
        ['shipment.completed', 'pengiriman', $admin],
        ['payment.recorded', 'pembayaran', $admin],
        ['payment.deleted', 'pembayaran', $admin],
    ]);

    expect(Activity::where('log_name', '!=', 'persediaan')->pluck('subject_id')->unique()->values()->all())->toBe([$this->order->id])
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
        'stock.recorded', 'order.submitted', 'offer.sent', 'offer.rejected', 'offer.sent', 'offer.expired',
        'offer.sent', 'offer.accepted', 'shipment.scheduled', 'shipment.rescheduled', 'order.cancelled',
    ])
        ->and(Activity::where('event', 'offer.rejected')->value('description'))->toEndWith('Alasan: Terlalu mahal')
        ->and(Activity::where('event', 'offer.expired')->value('causer_id'))->toBeNull()
        ->and(Activity::where('event', 'order.cancelled')->value('description'))->toBe("Pesanan {$this->order->code} dibatalkan oleh admin.");
});

describe('stock (T6.6)', function () {
    it('logs each stock-in once, with the actor, the movement and the note', function () {
        $movement = app(StockService::class)->recordIn('12500', '2026-12-03', 'Beli dari petani, Desa Contoh', $this->admin);

        $entry = Activity::where('event', 'stock.recorded')->latest('id')->first();

        expect(Activity::where('event', 'stock.recorded')->count())->toBe(2) // one from beforeEach
            ->and($entry->log_name)->toBe('persediaan')
            ->and($entry->causer_id)->toBe($this->admin->id)
            ->and($entry->subject->is($movement))->toBeTrue()
            ->and($entry->description)->toBe('Stok masuk 12.500 kg dicatat, tanggal 3 Des 2026. Catatan: Beli dari petani, Desa Contoh')
            ->and($entry->properties['qty_kg'])->toBe('12500.00');
    });

    it('logs each adjustment once with its sign and reason', function () {
        app(StockService::class)->recordAdjustment('-150', 'Susut timbangan', $this->admin);
        app(StockService::class)->recordAdjustment('25.5', 'Hitung ulang', $this->admin);

        expect(Activity::where('event', 'stock.adjusted')->orderBy('id')->pluck('description')->all())->toBe([
            'Penyesuaian stok −150 kg dicatat. Alasan: Susut timbangan',
            'Penyesuaian stok +25,5 kg dicatat. Alasan: Hitung ulang',
        ]);
    });

    it('logs nothing when the service refuses the write', function () {
        // Allocate 5.000 kg, then try to push on hand below it.
        $offer = $this->workflow->sendOffer($this->order, '5200', $this->admin);
        $this->workflow->accept($offer, $this->buyer->user);
        $before = Activity::count();

        expect(fn () => app(StockService::class)->recordAdjustment('-46000', 'Terlalu banyak', $this->admin))
            ->toThrow(DomainRuleException::class)
            ->and(fn () => app(StockService::class)->recordIn('0', today(), null, $this->admin))
            ->toThrow(DomainRuleException::class);

        expect(Activity::count())->toBe($before)
            ->and(Activity::where('event', 'stock.adjusted')->exists())->toBeFalse();
    });

    it('logs the stock pages\' forms too, and the log links to the stock page', function () {
        $this->actingAs($this->admin)
            ->post(route('admin.stock.in.store'), ['_form' => 'stock-in', 'qty_kg' => '1000', 'moved_at' => today()->toDateString(), 'source_note' => 'Dari form'])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('admin.activity.index', ['kategori' => 'persediaan']))
            ->assertOk()
            ->assertSee('Stok masuk 1.000 kg dicatat')
            ->assertSee('Lihat persediaan')
            ->assertSee(route('admin.stock.index'), false)
            ->assertDontSee('Lihat pesanan');
    });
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
