<?php

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\User;
use App\Services\OrderWorkflow;
use App\Services\StockService;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->customer = Customer::factory()->withUser()->create();
    $this->buyer = $this->customer->user;
    $this->stock = app(StockService::class);

    $this->order = Order::factory()->for($this->customer)->create(['qty_kg' => '10000']);
    $this->offer = app(OrderWorkflow::class)->sendOffer($this->order, '5600', $this->admin, today()->addDays(2), 'Harga minggu ini');
});

describe('offer card', function () {
    it('shows the card as in the preview: chip, qty, price, total, valid until and two buttons', function () {
        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertOk()
            ->assertSeeInOrder([
                'Penawaran harga', 'Perlu respons Anda',
                'Jumlah', '10.000 kg',
                'Harga / kg', 'Rp 5.600',
                'Total', 'Rp 56.000.000',
                'Berlaku hingga', tanggal(today()->addDays(2)),
                'Catatan admin:', 'Harga minggu ini',
                'Setujui harga', 'Tolak',
            ])
            ->assertSee(route('buyer.offers.accept', $this->offer))
            ->assertSee(route('buyer.offers.reject', $this->offer));
    });

    it('styles the accept confirm as the primary action of its dialog', function () {
        $html = $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))->getContent();

        expect($html)->toMatch('/<button[^>]*class="btn-primary"[^>]*form="accept-offer-form"|<button[^>]*form="accept-offer-form"[^>]*class="btn-primary"/');
    });

    it('shows no buttons on an offer past its valid-until date', function () {
        $this->travelTo(today()->addDays(3));

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertSee('Kedaluwarsa')
            ->assertSee('sudah lewat masa berlakunya')
            ->assertDontSee('Setujui harga')
            ->assertDontSee(route('buyer.offers.accept', $this->offer));
    });

    it('shows no card once the offer is answered', function () {
        $this->stock->recordIn('20000', today(), null, $this->admin);
        app(OrderWorkflow::class)->accept($this->offer, $this->buyer);

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $this->order))
            ->assertDontSee('Setujui harga')
            ->assertSee('Harga disepakati');
    });
});

describe('accept', function () {
    it('BB-09 accepts: Disetujui, deal price saved, available stock falls by qty', function () {
        $this->stock->recordIn('30000', today(), null, $this->admin);

        $this->actingAs($this->buyer)->post(route('buyer.offers.accept', $this->offer))
            ->assertRedirect(route('buyer.orders.show', $this->order))
            ->assertSessionHas('success');

        $order = $this->order->refresh();
        expect($order->status)->toBe(OrderStatus::Disetujui)
            ->and($order->agreed_price_per_kg)->toBe('5600.00')
            ->and($order->total_amount)->toBe('56000000.00')
            ->and($this->stock->available())->toBe('20000.00');
    });

    it('BB-10 shows a clear message and changes nothing when stock is short', function () {
        $this->stock->recordIn('7500', today(), null, $this->admin);

        $this->actingAs($this->buyer)->post(route('buyer.offers.accept', $this->offer))
            ->assertRedirect(route('buyer.orders.show', $this->order))
            ->assertSessionHas('error', 'Maaf, penawaran belum dapat disetujui. Stok tersedia tidak mencukupi: dibutuhkan 10.000 kg, tersedia 7.500 kg. Admin sudah diberi tahu dan akan menghubungi Anda.');

        expect($this->order->refresh()->status)->toBe(OrderStatus::Ditawarkan)
            ->and($this->offer->refresh()->status)->toBe(OfferStatus::Pending)
            ->and($this->stock->available())->toBe('7500.00');
    });

    it('refuses an expired offer with a flash message', function () {
        $this->stock->recordIn('30000', today(), null, $this->admin);
        $this->travelTo(today()->addDays(3));

        $this->actingAs($this->buyer)->post(route('buyer.offers.accept', $this->offer))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'kedaluwarsa'));

        expect($this->order->refresh()->status)->toBe(OrderStatus::Ditawarkan);
    });

    it("returns 403 on another buyer's offer", function () {
        $this->stock->recordIn('30000', today(), null, $this->admin);
        $stranger = Customer::factory()->withUser()->create()->user;

        $this->actingAs($stranger)->post(route('buyer.offers.accept', $this->offer))->assertForbidden();
        $this->actingAs($stranger)->post(route('buyer.offers.reject', $this->offer))->assertForbidden();

        expect($this->order->refresh()->status)->toBe(OrderStatus::Ditawarkan);
    });

    it('is closed to guests and admins', function () {
        $this->post(route('buyer.offers.accept', $this->offer))->assertRedirect(route('login'));
        $this->actingAs($this->admin)->post(route('buyer.offers.accept', $this->offer))->assertForbidden();
        $this->actingAs($this->admin)->post(route('buyer.offers.reject', $this->offer))->assertForbidden();
    });
});

describe('reject', function () {
    it('BB-11 rejects with a reason; the admin can then send a new offer', function () {
        $this->actingAs($this->buyer)
            ->post(route('buyer.offers.reject', $this->offer), ['reject_reason' => 'Mohon Rp 5.000/kg'])
            ->assertRedirect(route('buyer.orders.show', $this->order))
            ->assertSessionHas('success');

        expect($this->order->refresh()->status)->toBe(OrderStatus::DitolakPembeli)
            ->and($this->offer->refresh()->reject_reason)->toBe('Mohon Rp 5.000/kg');

        $this->actingAs($this->admin)->get(route('admin.orders.show', $this->order))->assertSee('Kirim penawaran baru');
    });

    it('rejects without a reason', function () {
        $this->actingAs($this->buyer)->post(route('buyer.offers.reject', $this->offer))->assertSessionHas('success');

        expect($this->offer->refresh()->status)->toBe(OfferStatus::Rejected)
            ->and($this->offer->reject_reason)->toBeNull();
    });

    it('refuses a second answer', function () {
        $this->actingAs($this->buyer)->post(route('buyer.offers.reject', $this->offer));

        $this->actingAs($this->buyer)->post(route('buyer.offers.accept', $this->offer))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah tidak menunggu respons'));

        expect(PriceOffer::find($this->offer->id)->status)->toBe(OfferStatus::Rejected);
    });
});
