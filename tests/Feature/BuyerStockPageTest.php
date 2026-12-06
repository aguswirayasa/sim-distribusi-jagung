<?php

use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Carbon;

describe('access', function () {
    it('redirects a guest to login', function () {
        $this->get('/pembeli/stok')->assertRedirect(route('login'));
    });

    it('returns 403 to an admin', function () {
        $this->actingAs(User::factory()->admin()->create())->get(route('buyer.stock.index'))->assertForbidden();
    });

    it('shows the page and the menu item to a buyer', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('buyer.stock.index'))
            ->assertOk()
            ->assertSee('Stok tersedia')
            ->assertSee(route('buyer.stock.index'));
    });
});

it('shows available stock from StockService in kg and ton, with the last update', function () {
    $admin = User::factory()->admin()->create();
    $stock = app(StockService::class);

    Carbon::setTestNow('2026-12-05 08:15:00');
    $stock->recordIn('30000', today(), 'Petani', $admin);
    Carbon::setTestNow('2026-12-06 09:30:00');
    Order::factory()->disetujui()->create(['qty_kg' => '7500', 'approved_at' => now()]);
    Carbon::setTestNow();

    expect($stock->available())->toBe('22500.00');

    $this->actingAs(User::factory()->create())
        ->get(route('buyer.stock.index'))
        ->assertSee('22.500')
        ->assertSee('22,5 ton')
        ->assertSee('Terakhir diperbarui 6 Des 2026, 09.30 WITA')
        ->assertDontSee('Stok sedang habis');
});

it('B-02 never shows a price', function () {
    $admin = User::factory()->admin()->create();
    app(StockService::class)->recordIn('30000', today(), null, $admin);
    Order::factory()->disetujui('5600')->create(['qty_kg' => '1000']);

    $response = $this->actingAs(User::factory()->create())->get(route('buyer.stock.index'));

    $response->assertOk();
    expect($response->getContent())->not->toContain('Rp ') // with the space: a random CSRF token may contain "Rp"
        ->and($response->getContent())->not->toContain('5.600')
        ->and($response->getContent())->not->toContain('harga/kg');
});

it('says when stock is sold out', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('buyer.stock.index'))
        ->assertSee('Stok sedang habis')
        ->assertSee('Terakhir diperbarui —');

    expect(StockMovement::count())->toBe(0);
});

it('links to the order form now that it exists (T3.2)', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('buyer.stock.index'))
        ->assertSee('Buat pesanan')
        ->assertSee(route('buyer.orders.create'))
        ->assertDontSee('Pemesanan online segera tersedia');
});
