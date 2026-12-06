<?php

use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PaymentService;
use App\Services\ShipmentService;
use App\Services\StockService;
use App\Support\Settings;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    app(StockService::class)->recordIn('100000', today(), null, $this->admin);
    Settings::set('bank_accounts', [['bank' => 'Bank Contoh', 'account_number' => '0000-1111-22', 'account_name' => 'UD Contoh']]);

    $this->me = Customer::factory()->withUser()->create();
    $this->other = Customer::factory()->withUser()->create();

    $setup = function (Customer $c, string $qty) {
        $offer = PriceOffer::factory()->for(Order::factory()->for($c)->ditawarkan()->qty($qty))->create();
        $approved = Order::factory()->for($c)->disetujui('5000')->qty($qty)->create();
        $shipment = app(ShipmentService::class)->schedule($approved, Vehicle::factory()->capacity('20000')->create(), Driver::factory()->create(), today(), $this->admin);
        app(ShipmentService::class)->dispatch($shipment, $this->admin);
        app(PaymentService::class)->record($approved, '1000000', today(), 'Bank Contoh', null, $this->admin);

        return [$offer->order, $approved, $shipment];
    };

    [$this->myOffer, $this->myOrder, $this->myShipment] = $setup($this->me, '4000');
    [$this->theirOffer, $this->theirOrder, $this->theirShipment] = $setup($this->other, '6000');
});

it('redirects a guest, refuses an admin and shows the dashboard to a buyer', function () {
    $this->get(route('buyer.dashboard'))->assertRedirect(route('login'));
    $this->actingAs($this->admin)->get(route('buyer.dashboard'))->assertForbidden();
    $this->actingAs($this->me->user)->get(route('buyer.dashboard'))->assertOk();
});

it('puts offers waiting for a response first, then deliveries, the balance and Buat pesanan', function () {
    $this->actingAs($this->me->user)->get(route('buyer.dashboard'))
        ->assertOk()
        ->assertSeeInOrder([
            'Penawaran menunggu respons Anda', $this->myOffer->code, 'Perlu respons Anda', 'Setujui atau tolak',
            'Pengiriman aktif', $this->myShipment->code, 'Dalam pengiriman',
            'Sisa tagihan', rupiah('19000000'), 'Bank Contoh', '0000-1111-22',
            'Buat pesanan',
        ])
        ->assertSee(route('buyer.orders.show', $this->myOffer), false)
        ->assertSee(route('buyer.orders.create'), false);
});

it('shows only the signed-in buyer\'s data', function () {
    $response = $this->actingAs($this->me->user)->get(route('buyer.dashboard'))->assertOk();

    $response->assertDontSee($this->theirOffer->code)
        ->assertDontSee($this->theirOrder->code)
        ->assertDontSee($this->theirShipment->code)
        ->assertDontSee(rupiah('29000000'))
        ->assertViewHas('outstanding', '19000000.00');

    $this->actingAs($this->other->user)->get(route('buyer.dashboard'))
        ->assertSee($this->theirOffer->code)
        ->assertSee($this->theirShipment->code)
        ->assertDontSee($this->myOffer->code)
        ->assertDontSee($this->myShipment->code)
        ->assertViewHas('outstanding', '29000000.00');
});

it('shows empty states for a new buyer, and nothing for a buyer without a customer row', function () {
    $new = Customer::factory()->withUser()->create();

    $this->actingAs($new->user)->get(route('buyer.dashboard'))
        ->assertOk()
        ->assertSee('Tidak ada penawaran yang menunggu respons Anda')
        ->assertSee('Belum ada pengiriman yang berjalan')
        ->assertSee('Tidak ada tagihan yang belum lunas')
        ->assertDontSee('0000-1111-22')
        ->assertDontSee($this->myOffer->code);

    $this->actingAs(User::factory()->create())->get(route('buyer.dashboard'))
        ->assertOk()
        ->assertSee('Tidak ada penawaran yang menunggu respons Anda')
        ->assertDontSee($this->myOffer->code)
        ->assertDontSee($this->theirOffer->code);
});

it('has one primary button', function () {
    expect(substr_count($this->actingAs($this->me->user)->get(route('buyer.dashboard'))->getContent(), 'btn-primary'))->toBe(1);
});
