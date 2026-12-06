<?php

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderWorkflow;
use App\Support\Settings;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->order = Order::factory()->for(Customer::factory()->withUser())->create();
});

it('expires an offer once its last valid day has passed, so the admin can offer again', function () {
    $this->travelTo('2026-12-10 09:00');
    Settings::set('offer_valid_days', 2);
    $offer = app(OrderWorkflow::class)->sendOffer($this->order, '5600', $this->admin); // valid until 12 Dec

    $this->travelTo('2026-12-12 23:30');
    $this->artisan('offers:expire')->expectsOutput('Tidak ada penawaran yang kedaluwarsa.')->assertSuccessful();
    expect($offer->refresh()->status)->toBe(OfferStatus::Pending);

    $this->travelTo('2026-12-13 00:30');
    $this->artisan('offers:expire')->expectsOutput('1 penawaran ditandai kedaluwarsa.')->assertSuccessful();

    expect($offer->refresh()->status)->toBe(OfferStatus::Expired)
        ->and($this->order->refresh()->status)->toBe(OrderStatus::MenungguPenawaran)
        ->and($this->order->status->canReceiveOffer())->toBeTrue();

    $this->actingAs($this->admin)->get(route('admin.orders.show', $this->order))
        ->assertSee('Kirim penawaran baru')
        ->assertSee('Kedaluwarsa');

    $this->actingAs($this->order->customer->user)->get(route('buyer.orders.show', $this->order))
        ->assertSee('Penawaran sebelumnya sudah kedaluwarsa');
});

it('is scheduled hourly', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $e) => str_contains((string) $e->command, 'offers:expire'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 * * * *');
});
