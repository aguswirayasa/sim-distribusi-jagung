<?php

use App\Models\Customer;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OrderWorkflow;
use App\Services\PaymentService;
use App\Services\ShipmentService;
use App\Services\StockService;

/*
| Regression tests for what the T6.1 screens sweep (tests/Browser/screens.spec.js) found.
| The sweep itself needs a browser; these pin each fix in the Pest suite.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

it('T6.1 marks the sidebar Profil link as the current page on /profile', function () {
    $html = $this->actingAs($this->admin)->get(route('profile.edit'))->assertOk()->getContent();

    expect($html)->toMatch('#<a href="'.preg_quote(route('profile.edit'), '#').'"[^>]*aria-current="page"#');
});

it('T6.1 marks the notification bell as the current page on the notification list', function () {
    $html = $this->actingAs($this->admin)->get(route('admin.notifications.index'))->assertOk()->getContent();

    expect($html)->toMatch('#<a\s+href="'.preg_quote(route('admin.notifications.index'), '#').'"[^>]*aria-current="page"#');
});

it('T6.1 draws the focus ring in the full focus colour (5.2:1 on white, not 1.8:1 at 40 %)', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain(':focus-visible { @apply outline-2 outline-offset-2 outline-focus; }')
        ->not->toContain('outline-focus/40');
});

describe('stacked tables on phones', function () {
    beforeEach(function () {
        app(StockService::class)->recordIn('20000', today(), 'Dari petani', $this->admin);
        $customer = Customer::factory()->withUser()->create(['name' => 'Pelanggan Dengan Nama Yang Cukup Panjang']);
        $workflow = app(OrderWorkflow::class);
        $order = $workflow->submit($customer, ['qty_kg' => '5000', 'destination_regency' => 'Bangli', 'destination_address' => 'Jl. Contoh'], $customer->user);
        $workflow->accept($workflow->sendOffer($order, '5000', $this->admin), $customer->user);
        $this->shipment = app(ShipmentService::class)->schedule($order->refresh(), Vehicle::factory()->capacity('10000')->create(), Driver::factory()->create(), today(), $this->admin);
        app(PaymentService::class)->record($order->refresh(), '1000000', today(), 'Bank Contoh', 'TRF-1', $this->admin);
    });

    it('T6.1 keeps an activity entry\'s text and its link in one element, so the row is not squeezed', function () {
        $html = $this->actingAs($this->admin)->get(route('admin.activity.index'))->assertOk()->getContent();

        expect($html)->toMatch('#<span>\s*Stok masuk 20\.000 kg dicatat[^<]*<a href="'.preg_quote(route('admin.stock.index'), '#').'"#');
    });

    it('T6.1 lets the customer cell use the full card width on phones', function (string $route) {
        $this->actingAs($this->admin)->get(route($route))
            ->assertOk()
            ->assertSee('<td class="max-w-48 whitespace-normal! break-words max-md:max-w-none">', false);
    })->with(['admin.shipments.index', 'admin.payments.index']);

    it('T6.1 never breaks a shipment code across lines in the timeline title', function () {
        $code = $this->shipment->code;

        $this->actingAs($this->admin)->get(route('admin.shipments.show', $this->shipment))
            ->assertSee("Status pengiriman <span class=whitespace-nowrap>{$code}</span>", false);

        $this->actingAs($this->shipment->order->customer->user)->get(route('buyer.orders.show', $this->shipment->order))
            ->assertSee("Status pengiriman <span class=whitespace-nowrap>{$code}</span>", false);
    });
});
