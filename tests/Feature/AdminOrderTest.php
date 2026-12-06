<?php

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\Shipment;
use App\Models\User;
use App\Services\StockService;
use App\Support\Settings;
use App\View\Components\Sidebar;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->customer = Customer::factory()->withUser()->create(['name' => 'Komang Uji', 'business_name' => 'UD Uji Pakan']);
});

describe('access', function () {
    it('redirects a guest to login', function () {
        $order = Order::factory()->create();

        $this->get('/admin/pesanan')->assertRedirect(route('login'));
        $this->get('/admin/pesanan/'.$order->id)->assertRedirect(route('login'));
        $this->post('/admin/pesanan/'.$order->id.'/penawaran', ['price_per_kg' => 5000])->assertRedirect(route('login'));
    });

    it('returns 403 to a buyer, even on their own order', function () {
        $order = Order::factory()->for($this->customer)->create();
        $buyer = $this->customer->user;

        $this->actingAs($buyer)->get(route('admin.orders.index'))->assertForbidden();
        $this->actingAs($buyer)->get(route('admin.orders.show', $order))->assertForbidden();
        $this->actingAs($buyer)->post(route('admin.orders.offers.store', $order), [
            'price_per_kg' => '1', 'valid_until' => today()->toDateString(),
        ])->assertForbidden();
        $this->actingAs($buyer)->post(route('admin.orders.cancel', $order), ['cancel_reason' => 'x'])->assertForbidden();

        expect(PriceOffer::count())->toBe(0)
            ->and($order->refresh()->status)->toBe(OrderStatus::MenungguPenawaran);
    });

    it('shows the pages to an admin', function () {
        $order = Order::factory()->for($this->customer)->create();

        $this->actingAs($this->admin)->get(route('admin.orders.index'))->assertOk()->assertSee($order->code);
        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertOk()->assertSee('Kirim penawaran harga');
    });
});

describe('index', function () {
    it('shows the Perlu penawaran count first and filters to it', function () {
        $waiting = Order::factory()->for($this->customer)->menungguPenawaran()->create();
        $rejected = Order::factory()->for($this->customer)->ditolakPembeli()->create();
        $approved = Order::factory()->for($this->customer)->disetujui()->create();

        $this->actingAs($this->admin)->get(route('admin.orders.index'))
            ->assertSeeInOrder(['Perlu penawaran', '2 pesanan', 'Daftar pesanan']);

        $this->actingAs($this->admin)->get(route('admin.orders.index', ['status' => 'perlu-penawaran']))
            ->assertSee($waiting->code)->assertSee($rejected->code)->assertDontSee($approved->code);
    });

    it('filters by status, regency, customer and date', function () {
        $other = Customer::factory()->create();
        $a = Order::factory()->for($this->customer)->disetujui()->create(['destination_regency' => 'Bangli', 'created_at' => '2026-12-01 09:00']);
        $b = Order::factory()->for($other)->create(['destination_regency' => 'Tabanan', 'created_at' => '2026-12-04 09:00']);

        $this->actingAs($this->admin);

        $this->get(route('admin.orders.index', ['status' => 'disetujui']))->assertSee($a->code)->assertDontSee($b->code);
        $this->get(route('admin.orders.index', ['kabupaten' => 'Tabanan']))->assertSee($b->code)->assertDontSee($a->code);
        $this->get(route('admin.orders.index', ['pelanggan' => $other->id]))->assertSee($b->code)->assertDontSee($a->code);
        $this->get(route('admin.orders.index', ['dari' => '2026-12-02', 'sampai' => '2026-12-05']))->assertSee($b->code)->assertDontSee($a->code);
    });

    it('drops invalid filters with a notice', function () {
        $order = Order::factory()->create();

        $this->actingAs($this->admin)->get(route('admin.orders.index', ['status' => 'hilang', 'dari' => 'besok']))
            ->assertOk()
            ->assertSee('Sebagian filter tidak valid')
            ->assertSee($order->code);
    });

    it('puts the waiting-for-offer count on the sidebar badge', function () {
        Order::factory()->count(2)->menungguPenawaran()->create();
        Order::factory()->ditolakPembeli()->create();
        Order::factory()->ditawarkan()->create();

        $this->actingAs($this->admin);
        $item = collect(Sidebar::itemsFor($this->admin))->firstWhere('label', 'Pesanan');

        expect($item['badge'])->toBe(3);
    });

    it('shows no badge when nothing waits', function () {
        $this->actingAs($this->admin);

        expect(collect(Sidebar::itemsFor($this->admin))->firstWhere('label', 'Pesanan')['badge'])->toBeNull();
    });
});

describe('show', function () {
    it('shows available stock beside the order quantity, and warns when it is short', function () {
        app(StockService::class)->recordIn('6000', today(), null, $this->admin);
        $order = Order::factory()->for($this->customer)->create(['qty_kg' => '8000']);

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))
            ->assertSeeInOrder(['Jumlah dipesan', '8.000 kg', 'Stok tersedia', '6.000 kg'])
            ->assertSee('Stok tidak cukup untuk pesanan ini');
    });

    it('defaults valid-until from Settings and wires the live total', function () {
        Settings::set('offer_valid_days', 4);
        $order = Order::factory()->for($this->customer)->create(['qty_kg' => '2500']);

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))
            ->assertSee('value="'.today()->addDays(4)->toDateString().'"', false)
            ->assertSee('qty: 2500', false)
            ->assertSee('x-model="price"', false)
            // The live total parses "5.600" / "Rp 5.600" like ParsesIndonesianNumbers does.
            ->assertSee('ParsesIndonesianNumbers', false)
            ->assertSee("replace(/^Rp\\.?\\s*/i, '')", false)
            ->assertSee('/^-?\\d{1,3}(\\.\\d{3})+(,\\d+)?$/', false);
    });

    it('shows the open offer instead of the form while the buyer has to answer', function () {
        $order = Order::factory()->for($this->customer)->ditawarkan()->create(['qty_kg' => '1000']);
        PriceOffer::factory()->for($order)->price('5500')->create();

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))
            ->assertSee('Penawaran terbuka')
            ->assertSee('Rp 5.500.000')
            ->assertDontSee('Kirim penawaran');
    });

    it('lists the offer history with the buyer reason, newest first', function () {
        $order = Order::factory()->for($this->customer)->ditolakPembeli()->create(['qty_kg' => '1000']);
        PriceOffer::factory()->for($order)->price('5300')->expired()->create();
        PriceOffer::factory()->for($order)->price('5600')->rejected('Mohon Rp 5.000/kg')->create();

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))
            ->assertSee('Kirim penawaran baru')
            ->assertSee('Alasan pembeli menolak:')
            ->assertSeeInOrder(['Riwayat penawaran', 'Rp 5.600', 'Ditolak', 'Alasan: Mohon Rp 5.000/kg', 'Rp 5.300', 'Kedaluwarsa']);
    });
});

describe('send offer', function () {
    it('BB-08 (admin side) sends an offer and sets Ditawarkan', function () {
        $order = Order::factory()->for($this->customer)->create(['qty_kg' => '10000']);

        $this->actingAs($this->admin)
            ->post(route('admin.orders.offers.store', $order), [
                'price_per_kg' => '5.600',
                'valid_until' => today()->addDays(2)->toDateString(),
                'admin_note' => 'Termasuk ongkos kirim',
            ])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Rp 5.600/kg') && str_contains($m, 'Rp 56.000.000'));

        $offer = PriceOffer::sole();
        expect($order->refresh()->status)->toBe(OrderStatus::Ditawarkan)
            ->and($offer->price_per_kg)->toBe('5600.00')
            ->and($offer->total_amount)->toBe('56000000.00')
            ->and($offer->offered_by)->toBe($this->admin->id)
            ->and($offer->admin_note)->toBe('Termasuk ongkos kirim');
    });

    it('validates the price and date', function (array $input, string $field) {
        $order = Order::factory()->for($this->customer)->create();

        $this->actingAs($this->admin)
            ->post(route('admin.orders.offers.store', $order), array_merge([
                'price_per_kg' => '5000', 'valid_until' => today()->toDateString(),
            ], $input))
            ->assertSessionHasErrors($field);

        expect(PriceOffer::count())->toBe(0);
    })->with([
        'nol' => [['price_per_kg' => '0'], 'price_per_kg'],
        'teks' => [['price_per_kg' => 'murah'], 'price_per_kg'],
        'negatif' => [['price_per_kg' => '-10'], 'price_per_kg'],
        'kemarin' => [['valid_until' => '2000-01-01'], 'valid_until'],
        'kosong' => [['valid_until' => ''], 'valid_until'],
    ]);

    it('refuses an offer in a status that does not allow one, as a flash message', function (OrderStatus $status) {
        $order = Order::factory()->for($this->customer)->status($status)->create();

        $this->actingAs($this->admin)
            ->post(route('admin.orders.offers.store', $order), ['price_per_kg' => '5000', 'valid_until' => today()->toDateString()])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Penawaran tidak dapat dikirim'));

        expect(PriceOffer::count())->toBe(0)
            ->and($order->refresh()->status)->toBe($status);
    })->with([
        OrderStatus::Ditawarkan,
        OrderStatus::Disetujui,
        OrderStatus::Dijadwalkan,
        OrderStatus::DalamPengiriman,
        OrderStatus::Selesai,
        OrderStatus::Dibatalkan,
    ]);
});

describe('cancel', function () {
    it('rejects an order with a required reason', function () {
        $order = Order::factory()->for($this->customer)->create();

        $this->actingAs($this->admin)->post(route('admin.orders.cancel', $order), ['cancel_reason' => ''])
            ->assertSessionHasErrors('cancel_reason');
        expect($order->refresh()->status)->toBe(OrderStatus::MenungguPenawaran);

        $this->actingAs($this->admin)->post(route('admin.orders.cancel', $order), ['cancel_reason' => 'Stok tidak mencukupi'])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('success');

        expect($order->refresh()->status)->toBe(OrderStatus::Dibatalkan)
            ->and($order->cancelled_by)->toBe($this->admin->id)
            ->and($order->cancel_reason)->toBe('Stok tidak mencukupi');
    });

    it('cancels a scheduled order, freeing stock and the shipment', function () {
        app(StockService::class)->recordIn('10000', today(), null, $this->admin);
        $order = Order::factory()->for($this->customer)->dijadwalkan()->create(['qty_kg' => '4000']);
        $shipment = Shipment::factory()->for($order)->create();

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))
            ->assertSee('Alokasi 4.000 kg dilepas kembali ke stok tersedia dan jadwal pengirimannya dibatalkan');

        $this->actingAs($this->admin)->post(route('admin.orders.cancel', $order), ['cancel_reason' => 'Pembeli menunda']);

        expect($order->refresh()->status)->toBe(OrderStatus::Dibatalkan)
            ->and($shipment->refresh()->cancelled_at)->not->toBeNull()
            ->and(app(StockService::class)->available())->toBe('10000.00');
    });

    it('refuses after dispatch with a flash message, never a 500', function () {
        $order = Order::factory()->for($this->customer)->dalamPengiriman()->create();

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertDontSee('Batalkan pesanan');

        $this->actingAs($this->admin)->post(route('admin.orders.cancel', $order), ['cancel_reason' => 'Coba'])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak dapat dibatalkan'));

        expect($order->refresh()->status)->toBe(OrderStatus::DalamPengiriman);
    });

    it('closes the open offer', function () {
        $order = Order::factory()->for($this->customer)->ditawarkan()->create();
        $offer = PriceOffer::factory()->for($order)->create();

        $this->actingAs($this->admin)->post(route('admin.orders.cancel', $order), ['cancel_reason' => 'Ditutup']);

        expect($offer->refresh()->status)->toBe(OfferStatus::Superseded);
    });
});
