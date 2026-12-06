<?php

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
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
use App\Models\Shipment;
use App\Models\User;
use App\Services\OrderWorkflow;
use App\Services\StockService;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->customer = Customer::factory()->withUser()->create();
    $this->buyer = $this->customer->user;
    $this->stock = app(StockService::class);
    $this->workflow = app(OrderWorkflow::class);
});

function orderData(array $overrides = []): array
{
    return array_merge([
        'qty_kg' => '8000',
        'destination_regency' => 'Bangli',
        'destination_address' => 'Jl. Uji No. 1',
        'requested_date' => now()->addDays(5)->toDateString(),
        'notes' => 'Bongkar di gudang belakang',
    ], $overrides);
}

function offeredOrder(array $attributes = [], string $price = '5600'): array
{
    $order = Order::factory()->for(test()->customer)->create(array_merge(['qty_kg' => '10000'], $attributes));
    $offer = test()->workflow->sendOffer($order, $price, test()->admin);

    return [$order->refresh(), $offer];
}

it('rounds qty × price half up to the cent', function (string $qty, string $price, string $total) {
    expect(OrderWorkflow::multiply($qty, $price))->toBe($total);
})->with([
    ['10000', '5600', '56000000.00'],
    ['12345.67', '5250.50', '64820940.34'],
    ['0.01', '0.01', '0.00'],
    ['0.01', '0.50', '0.01'],
    ['999999.99', '1000000.00', '999999990000.00'],
]);

describe('submit', function () {
    it('BB-07 creates a Menunggu penawaran order and leaves available stock unchanged', function () {
        Event::fake([OrderSubmitted::class]);
        $this->stock->recordIn('20000', today(), null, $this->admin);

        $order = $this->workflow->submit($this->customer, orderData(), $this->buyer);

        expect($order->status)->toBe(OrderStatus::MenungguPenawaran)
            ->and($order->qty_kg)->toBe('8000.00')
            ->and($order->customer_id)->toBe($this->customer->id)
            ->and($order->created_by)->toBe($this->buyer->id)
            ->and($order->code)->toStartWith('ORD-'.now()->format('ym').'-')
            ->and($order->agreed_price_per_kg)->toBeNull()
            ->and($this->stock->available())->toBe('20000.00');

        Event::assertDispatched(OrderSubmitted::class, fn ($e) => $e->order->is($order) && $e->by->is($this->buyer));
    });

    it('records the admin as creator of a phone order', function () {
        $order = $this->workflow->submit($this->customer, orderData(), $this->admin);

        expect($order->created_by)->toBe($this->admin->id);
    });

    it('refuses a zero quantity', function () {
        $this->workflow->submit($this->customer, orderData(['qty_kg' => '0']), $this->buyer);
    })->throws(DomainRuleException::class, 'Jumlah harus lebih dari 0 kg.');

    it('retries once when the order code collides (review note)', function () {
        $first = $this->workflow->submit($this->customer, orderData(), $this->buyer);

        // Simulate the race: the first attempt picks a code another request already took.
        $collisions = 1;
        Order::creating(function (Order $order) use ($first, &$collisions) {
            if ($collisions-- > 0) {
                $order->code = $first->code;
            }
        });

        $second = $this->workflow->submit($this->customer, orderData(), $this->buyer);

        expect($second->exists)->toBeTrue()
            ->and($second->code)->not->toBe($first->code)
            ->and(Order::count())->toBe(2);
    });

    it('gives up after the retry also collides', function () {
        $first = $this->workflow->submit($this->customer, orderData(), $this->buyer);
        Order::creating(fn (Order $order) => $order->code = $first->code);

        expect(fn () => $this->workflow->submit($this->customer, orderData(), $this->buyer))
            ->toThrow(UniqueConstraintViolationException::class);
        expect(Order::count())->toBe(1);
    });
});

describe('sendOffer', function () {
    it('BB-08 sets Ditawarkan with total = qty × price and a default validity from Settings', function () {
        Event::fake([OfferSent::class]);
        Settings::set('offer_valid_days', 3);
        $order = Order::factory()->for($this->customer)->create(['qty_kg' => '12345.67']);

        $offer = $this->workflow->sendOffer($order, '5250.50', $this->admin, note: 'Harga minggu ini');

        expect($order->status)->toBe(OrderStatus::Ditawarkan)
            ->and($offer->status)->toBe(OfferStatus::Pending)
            ->and($offer->price_per_kg)->toBe('5250.50')
            ->and($offer->total_amount)->toBe('64820940.34') // 12345.67 × 5250.50 = 64820940.335, rounded half up
            ->and($offer->valid_until->toDateString())->toBe(today()->addDays(3)->toDateString())
            ->and($offer->admin_note)->toBe('Harga minggu ini')
            ->and($offer->offered_by)->toBe($this->admin->id);

        expect(PriceOffer::find($offer->id)->getRawOriginal('total_amount'))->toEqual('64820940.34');
        Event::assertDispatched(OfferSent::class, fn ($e) => $e->offer->is($offer));
    });

    it('accepts an explicit valid-until date', function () {
        $order = Order::factory()->for($this->customer)->create();

        $offer = $this->workflow->sendOffer($order, '5000', $this->admin, now()->addDays(7)->toDateString());

        expect($offer->valid_until->toDateString())->toBe(now()->addDays(7)->toDateString());
    });

    it('refuses a valid-until date in the past', function () {
        $order = Order::factory()->for($this->customer)->create();

        $this->workflow->sendOffer($order, '5000', $this->admin, now()->subDay());
    })->throws(DomainRuleException::class, 'tidak boleh sebelum hari ini');

    it('refuses a zero price', function () {
        $order = Order::factory()->for($this->customer)->create();

        $this->workflow->sendOffer($order, '0', $this->admin);
    })->throws(DomainRuleException::class, 'Harga per kg harus lebih dari Rp 0.');

    it('BB-11 sends a new offer after the buyer rejected, keeping the old one as history', function () {
        [$order, $first] = offeredOrder();
        $this->workflow->reject($first, $this->buyer, 'Terlalu mahal');

        $second = $this->workflow->sendOffer($order, '5400', $this->admin);

        expect($order->refresh()->status)->toBe(OrderStatus::Ditawarkan)
            ->and($first->refresh()->status)->toBe(OfferStatus::Rejected)
            ->and($second->status)->toBe(OfferStatus::Pending)
            ->and($order->offers()->count())->toBe(2);
    });

    it('R2 supersedes a stray open offer so an order never has two pending offers', function () {
        $order = Order::factory()->for($this->customer)->ditolakPembeli()->create();
        $stray = PriceOffer::factory()->for($order)->create(); // pending, e.g. left by bad data

        $offer = $this->workflow->sendOffer($order, '5000', $this->admin);

        expect($stray->refresh()->status)->toBe(OfferStatus::Superseded)
            ->and($order->offers()->open()->pluck('id')->all())->toBe([$offer->id]);
    });

    it('refuses an offer while one is already open (R2)', function () {
        [$order] = offeredOrder();

        expect(fn () => $this->workflow->sendOffer($order, '5000', $this->admin))
            ->toThrow(DomainRuleException::class, 'Penawaran tidak dapat dikirim');
        expect($order->offers()->count())->toBe(1);
    });

    it('refuses an offer in every status that cannot receive one', function (OrderStatus $status) {
        $order = Order::factory()->for($this->customer)->status($status)->create();

        expect(fn () => $this->workflow->sendOffer($order, '5000', $this->admin))
            ->toThrow(DomainRuleException::class, 'Penawaran tidak dapat dikirim');
        expect($order->refresh()->status)->toBe($status)
            ->and(PriceOffer::count())->toBe(0);
    })->with([
        'Disetujui' => OrderStatus::Disetujui,
        'Dijadwalkan' => OrderStatus::Dijadwalkan,
        'Dalam pengiriman' => OrderStatus::DalamPengiriman,
        'Selesai' => OrderStatus::Selesai,
        'Dibatalkan' => OrderStatus::Dibatalkan,
    ]);
});

describe('accept', function () {
    it('BB-09 sets Disetujui with the deal price and allocates the stock', function () {
        Event::fake([OfferAccepted::class]);
        $this->stock->recordIn('30000', today(), null, $this->admin);
        [$order, $offer] = offeredOrder(['qty_kg' => '10000'], '5600');

        $this->travel(1)->hours();
        $result = $this->workflow->accept($offer, $this->buyer);

        $order->refresh();
        expect($order->status)->toBe(OrderStatus::Disetujui)
            ->and($result->is($order))->toBeTrue()
            ->and($order->agreed_price_per_kg)->toBe('5600.00')
            ->and($order->total_amount)->toBe('56000000.00')
            ->and($order->approved_at->toDateTimeString())->toBe(now()->toDateTimeString())
            ->and($offer->refresh()->status)->toBe(OfferStatus::Accepted)
            ->and($offer->responded_at)->not->toBeNull()
            ->and($this->stock->available())->toBe('20000.00');

        Event::assertDispatched(OfferAccepted::class, fn ($e) => $e->offer->is($offer) && $e->by->is($this->buyer));
    });

    it('accepts on the last valid day', function () {
        $this->stock->recordIn('30000', today(), null, $this->admin);
        [$order, $offer] = offeredOrder();

        $this->travelTo($offer->valid_until->copy()->setTime(23, 59));
        $this->workflow->accept($offer, $this->buyer);

        expect($order->refresh()->status)->toBe(OrderStatus::Disetujui);
    });

    it('BB-10 refuses when stock is no longer enough and changes nothing', function () {
        Event::fake([OfferAccepted::class, OfferAcceptBlocked::class]);
        $this->stock->recordIn('15000', today(), null, $this->admin);
        [$order, $offer] = offeredOrder(['qty_kg' => '10000']);
        Order::factory()->disetujui()->create(['qty_kg' => '6000']); // another buyer got there first

        expect(fn () => $this->workflow->accept($offer, $this->buyer))
            ->toThrow(InsufficientStockException::class, 'Stok tersedia tidak mencukupi: dibutuhkan 10.000 kg, tersedia 9.000 kg.');

        $order->refresh();
        expect($order->status)->toBe(OrderStatus::Ditawarkan)
            ->and($order->agreed_price_per_kg)->toBeNull()
            ->and($order->approved_at)->toBeNull()
            ->and($offer->refresh()->status)->toBe(OfferStatus::Pending)
            ->and($this->stock->available())->toBe('9000.00');

        Event::assertNotDispatched(OfferAccepted::class);
        Event::assertDispatched(OfferAcceptBlocked::class, fn ($e) => $e->offer->is($offer) && $e->reason->availableKg === '9000.00');
    });

    it('refuses an offer past its valid-until date', function () {
        $this->stock->recordIn('30000', today(), null, $this->admin);
        [$order, $offer] = offeredOrder();

        $this->travelTo($offer->valid_until->copy()->addDay());

        expect(fn () => $this->workflow->accept($offer, $this->buyer))
            ->toThrow(DomainRuleException::class, 'sudah kedaluwarsa');
        expect($order->refresh()->status)->toBe(OrderStatus::Ditawarkan);
    });

    it('refuses an offer that is no longer open', function (string $state) {
        $this->stock->recordIn('30000', today(), null, $this->admin);
        $order = Order::factory()->for($this->customer)->ditawarkan()->create();
        $offer = PriceOffer::factory()->for($order)->{$state}()->create();

        expect(fn () => $this->workflow->accept($offer, $this->buyer))
            ->toThrow(DomainRuleException::class, 'sudah tidak menunggu respons');
        expect($order->refresh()->status)->toBe(OrderStatus::Ditawarkan);
    })->with(['superseded', 'expired', 'rejected', 'accepted']);

    it('refuses when the order was cancelled meanwhile', function () {
        $this->stock->recordIn('30000', today(), null, $this->admin);
        [$order, $offer] = offeredOrder();
        $this->workflow->cancelByAdmin($order, $this->admin, 'Stok untuk pelanggan lain');

        expect(fn () => $this->workflow->accept($offer, $this->buyer))
            ->toThrow(DomainRuleException::class, 'sudah tidak menunggu respons');
        expect($order->refresh()->status)->toBe(OrderStatus::Dibatalkan);
    });

    it('refuses a second accept of the same offer', function () {
        $this->stock->recordIn('30000', today(), null, $this->admin);
        [$order, $offer] = offeredOrder(['qty_kg' => '10000']);
        $this->workflow->accept($offer, $this->buyer);

        expect(fn () => $this->workflow->accept($offer, $this->buyer))->toThrow(DomainRuleException::class);
        expect($this->stock->allocated())->toBe('10000.00');
    });
});

describe('reject', function () {
    it('BB-11 sets Ditolak pembeli with the reason, and the admin can offer again', function () {
        Event::fake([OfferRejected::class]);
        [$order, $offer] = offeredOrder();

        $this->workflow->reject($offer, $this->buyer, '  Harga terlalu tinggi  ');

        expect($order->refresh()->status)->toBe(OrderStatus::DitolakPembeli)
            ->and($order->status->canReceiveOffer())->toBeTrue()
            ->and($offer->refresh()->status)->toBe(OfferStatus::Rejected)
            ->and($offer->reject_reason)->toBe('Harga terlalu tinggi')
            ->and($offer->responded_at)->not->toBeNull();

        Event::assertDispatched(OfferRejected::class, fn ($e) => $e->offer->is($offer));
    });

    it('takes no reason', function () {
        [$order, $offer] = offeredOrder();

        $this->workflow->reject($offer, $this->buyer, '');

        expect($offer->refresh()->reject_reason)->toBeNull()
            ->and($order->refresh()->status)->toBe(OrderStatus::DitolakPembeli);
    });

    it('refuses an offer that is no longer open', function () {
        [$order, $offer] = offeredOrder();
        $this->workflow->reject($offer, $this->buyer);

        expect(fn () => $this->workflow->reject($offer, $this->buyer))
            ->toThrow(DomainRuleException::class, 'sudah tidak menunggu respons');
    });

    it('refuses an expired offer', function () {
        [$order, $offer] = offeredOrder();
        $this->travelTo($offer->valid_until->copy()->addDays(2));

        expect(fn () => $this->workflow->reject($offer, $this->buyer))
            ->toThrow(DomainRuleException::class, 'sudah kedaluwarsa');
    });
});

describe('cancelByBuyer', function () {
    it('cancels while the order is cancellable by the buyer', function (OrderStatus $status) {
        Event::fake([OrderCancelled::class]);
        $order = Order::factory()->for($this->customer)->status($status)->create();

        $this->workflow->cancelByBuyer($order, $this->buyer, 'Kebutuhan berubah');

        expect($order->refresh()->status)->toBe(OrderStatus::Dibatalkan)
            ->and($order->cancelled_at)->not->toBeNull()
            ->and($order->cancelled_by)->toBe($this->buyer->id)
            ->and($order->cancel_reason)->toBe('Kebutuhan berubah');

        Event::assertDispatched(OrderCancelled::class, fn ($e) => $e->byBuyer && $e->order->is($order));
    })->with([
        'Menunggu penawaran' => OrderStatus::MenungguPenawaran,
        'Ditawarkan' => OrderStatus::Ditawarkan,
        'Ditolak pembeli' => OrderStatus::DitolakPembeli,
    ]);

    it('closes the open offer as rejected', function () {
        [$order, $offer] = offeredOrder();

        $this->workflow->cancelByBuyer($order, $this->buyer);

        expect($offer->refresh()->status)->toBe(OfferStatus::Rejected)
            ->and($order->refresh()->cancel_reason)->toBeNull()
            ->and(PriceOffer::open()->count())->toBe(0);
    });

    it('refuses once the offer is accepted, or later', function (OrderStatus $status) {
        $order = Order::factory()->for($this->customer)->status($status)->create();

        $cancelledAt = $order->cancelled_at?->toDateTimeString();

        expect(fn () => $this->workflow->cancelByBuyer($order, $this->buyer))
            ->toThrow(DomainRuleException::class, 'tidak dapat dibatalkan');
        expect($order->refresh()->status)->toBe($status)
            ->and($order->cancelled_at?->toDateTimeString())->toBe($cancelledAt)
            ->and($order->cancelled_by)->not->toBe($this->buyer->id);
    })->with([
        'Disetujui' => OrderStatus::Disetujui,
        'Dijadwalkan' => OrderStatus::Dijadwalkan,
        'Dalam pengiriman' => OrderStatus::DalamPengiriman,
        'Selesai' => OrderStatus::Selesai,
        'Dibatalkan' => OrderStatus::Dibatalkan,
    ]);
});

describe('cancelByAdmin', function () {
    it('R6 frees the allocation of an accepted order', function () {
        Event::fake([OrderCancelled::class]);
        $this->stock->recordIn('20000', today(), null, $this->admin);
        $order = Order::factory()->for($this->customer)->disetujui()->create(['qty_kg' => '8000']);
        expect($this->stock->available())->toBe('12000.00');

        $this->workflow->cancelByAdmin($order, $this->admin, 'Truk rusak, pesanan ditutup');

        expect($order->refresh()->status)->toBe(OrderStatus::Dibatalkan)
            ->and($order->cancelled_by)->toBe($this->admin->id)
            ->and($order->cancel_reason)->toBe('Truk rusak, pesanan ditutup')
            ->and($this->stock->available())->toBe('20000.00');

        Event::assertDispatched(OrderCancelled::class, fn ($e) => ! $e->byBuyer);
    });

    it('marks the scheduled shipment cancelled and frees the allocation', function () {
        $this->stock->recordIn('20000', today(), null, $this->admin);
        $order = Order::factory()->for($this->customer)->dijadwalkan()->create(['qty_kg' => '8000']);
        $shipment = Shipment::factory()->for($order)->create();

        $this->workflow->cancelByAdmin($order, $this->admin, 'Pembeli minta tunda');

        expect($shipment->refresh()->cancelled_at)->not->toBeNull()
            ->and($shipment->status)->toBe(ShipmentStatus::Dijadwalkan)
            ->and(Shipment::active()->count())->toBe(0)
            ->and($this->stock->available())->toBe('20000.00');
    });

    it('closes an open offer as superseded', function () {
        [$order, $offer] = offeredOrder();

        $this->workflow->cancelByAdmin($order, $this->admin, 'Stok habis');

        expect($offer->refresh()->status)->toBe(OfferStatus::Superseded);
    });

    it('cancels in every status before dispatch', function (OrderStatus $status) {
        $order = Order::factory()->for($this->customer)->status($status)->create();

        $this->workflow->cancelByAdmin($order, $this->admin, 'Alasan');

        expect($order->refresh()->status)->toBe(OrderStatus::Dibatalkan);
    })->with([
        OrderStatus::MenungguPenawaran,
        OrderStatus::Ditawarkan,
        OrderStatus::DitolakPembeli,
        OrderStatus::Disetujui,
        OrderStatus::Dijadwalkan,
    ]);

    it('refuses after dispatch', function (OrderStatus $status) {
        $order = Order::factory()->for($this->customer)->status($status)->create();

        expect(fn () => $this->workflow->cancelByAdmin($order, $this->admin, 'Alasan'))
            ->toThrow(DomainRuleException::class, 'tidak dapat dibatalkan');
        expect($order->refresh()->status)->toBe($status);
    })->with([
        OrderStatus::DalamPengiriman,
        OrderStatus::Selesai,
        OrderStatus::Dibatalkan,
    ]);
});

describe('expireOffers', function () {
    it('expires offers past valid-until and returns their orders to Menunggu penawaran', function () {
        Event::fake([OfferExpired::class]);
        Settings::set('offer_valid_days', 2);
        [$old, $oldOffer] = offeredOrder();
        $this->travel(2)->days();
        [$fresh, $freshOffer] = offeredOrder();

        // Day 3 after the first offer: its last valid day (day 2) has passed.
        $this->travel(1)->days();
        $count = $this->workflow->expireOffers();

        expect($count)->toBe(1)
            ->and($oldOffer->refresh()->status)->toBe(OfferStatus::Expired)
            ->and($old->refresh()->status)->toBe(OrderStatus::MenungguPenawaran)
            ->and($old->status->canReceiveOffer())->toBeTrue()
            ->and($freshOffer->refresh()->status)->toBe(OfferStatus::Pending)
            ->and($fresh->refresh()->status)->toBe(OrderStatus::Ditawarkan);

        Event::assertDispatchedTimes(OfferExpired::class, 1);

        // Running again changes nothing.
        expect($this->workflow->expireOffers())->toBe(0);
    });

    it('keeps an offer on its last valid day', function () {
        [$order, $offer] = offeredOrder();
        $this->travelTo($offer->valid_until->copy()->setTime(23, 0));

        expect($this->workflow->expireOffers())->toBe(0)
            ->and($offer->refresh()->status)->toBe(OfferStatus::Pending);
    });

    it('lets the admin send a new offer after expiry', function () {
        [$order, $offer] = offeredOrder();
        $this->travelTo($offer->valid_until->copy()->addDay());
        $this->workflow->expireOffers();

        $new = $this->workflow->sendOffer($order, '5100', $this->admin);

        expect($order->refresh()->status)->toBe(OrderStatus::Ditawarkan)
            ->and($new->valid_until->gt($offer->valid_until))->toBeTrue();
    });
});

describe('shipment hooks for M4', function () {
    it('moves an order through Dijadwalkan, Dalam pengiriman and Selesai', function () {
        $order = Order::factory()->for($this->customer)->disetujui()->create();

        $this->workflow->markScheduled($order);
        expect($order->refresh()->status)->toBe(OrderStatus::Dijadwalkan);

        $this->workflow->markDispatched($order);
        expect($order->refresh()->status)->toBe(OrderStatus::DalamPengiriman);

        $this->workflow->markCompleted($order);
        expect($order->refresh()->status)->toBe(OrderStatus::Selesai)
            ->and($order->completed_at)->not->toBeNull();
    });

    it('refuses to skip or go back', function () {
        $order = Order::factory()->for($this->customer)->disetujui()->create();

        expect(fn () => $this->workflow->markDispatched($order))->toThrow(DomainRuleException::class, 'tidak dapat diubah dari "Disetujui" ke "Dalam pengiriman"');
        expect(fn () => $this->workflow->markCompleted($order))->toThrow(DomainRuleException::class);
        expect($order->refresh()->status)->toBe(OrderStatus::Disetujui);
    });
});

describe('transitions', function () {
    it('fires OrderStatusChanged for each status change, after commit', function () {
        Event::fake([OrderStatusChanged::class]);
        $this->stock->recordIn('30000', today(), null, $this->admin);
        [$order, $offer] = offeredOrder();
        $this->workflow->accept($offer, $this->buyer);

        Event::assertDispatched(OrderStatusChanged::class, fn ($e) => $e->from === OrderStatus::MenungguPenawaran && $e->to === OrderStatus::Ditawarkan);
        Event::assertDispatched(OrderStatusChanged::class, fn ($e) => $e->from === OrderStatus::Ditawarkan && $e->to === OrderStatus::Disetujui);
        Event::assertDispatchedTimes(OrderStatusChanged::class, 2);
    });

    it('does not fire events for a change that rolled back', function () {
        Event::fake([OrderStatusChanged::class, OfferAccepted::class]);
        [$order, $offer] = offeredOrder(); // no stock at all
        Event::fake([OrderStatusChanged::class, OfferAccepted::class]);

        expect(fn () => $this->workflow->accept($offer, $this->buyer))->toThrow(InsufficientStockException::class);

        Event::assertNotDispatched(OrderStatusChanged::class);
        Event::assertNotDispatched(OfferAccepted::class);
    });
});
