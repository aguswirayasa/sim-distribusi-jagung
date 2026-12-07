<?php

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\User;
use App\Services\StockService;
use App\Support\Settings;

beforeEach(function () {
    $this->customer = Customer::factory()->withUser()->create([
        'regency' => 'Tabanan',
        'address' => 'Jl. Profil No. 7, Tabanan',
    ]);
    $this->buyer = $this->customer->user;
});

function validOrder(array $overrides = []): array
{
    return array_merge([
        'qty_kg' => '8000',
        'destination_regency' => 'Bangli',
        'destination_address' => 'Jl. Tujuan No. 3',
        'requested_date' => now()->addDays(4)->toDateString(),
        'notes' => 'Bongkar pagi',
    ], $overrides);
}

describe('access', function () {
    it('redirects a guest to login', function () {
        $order = Order::factory()->for($this->customer)->create();

        $this->get('/pembeli/pesanan')->assertRedirect(route('login'));
        $this->get('/pembeli/pesanan/tambah')->assertRedirect(route('login'));
        $this->get('/pembeli/pesanan/'.$order->id)->assertRedirect(route('login'));
        $this->post('/pembeli/pesanan', validOrder())->assertRedirect(route('login'));
    });

    it('returns 403 to an admin', function () {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->for($this->customer)->create();

        $this->actingAs($admin)->get(route('buyer.orders.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('buyer.orders.create'))->assertForbidden();
        $this->actingAs($admin)->get(route('buyer.orders.show', $order))->assertForbidden();
        $this->actingAs($admin)->post(route('buyer.orders.store'), validOrder())->assertForbidden();
    });

    it('shows the pages and the menu item to a buyer', function () {
        $order = Order::factory()->for($this->customer)->create();

        $this->actingAs($this->buyer)->get(route('buyer.orders.index'))->assertOk()->assertSee('Pesanan saya');
        $this->actingAs($this->buyer)->get(route('buyer.orders.create'))->assertOk()->assertSee('Kirim pesanan');
        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $order))->assertOk()->assertSee($order->code);
    });

    it("returns 403 on another customer's order, and never lists it", function () {
        $other = Order::factory()->for(Customer::factory()->withUser())->create(['qty_kg' => '4321']);

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $other))->assertForbidden();
        $this->actingAs($this->buyer)->post(route('buyer.orders.cancel', $other))->assertForbidden();
        $this->actingAs($this->buyer)->get(route('buyer.orders.index'))->assertDontSee($other->code);

        expect($other->refresh()->status)->toBe(OrderStatus::MenungguPenawaran);
    });
});

describe('create', function () {
    it('pre-fills the address and regency from the profile, with regencies from Settings', function () {
        Settings::set('regencies', ['Bangli', 'Tabanan', 'Gianyar']);

        $this->actingAs($this->buyer)->get(route('buyer.orders.create'))
            ->assertSee('Jl. Profil No. 7, Tabanan')
            ->assertSee('<option value="Tabanan" selected>', false)
            ->assertSee('<option value="Gianyar"', false)
            ->assertDontSee('Karangasem')
            ->assertDontSee('Rp '); // with the space: a random CSRF token may contain "Rp"
    });

    it('BB-07 stores a Menunggu penawaran order without touching available stock', function () {
        app(StockService::class)->recordIn('20000', today(), null, User::factory()->admin()->create());

        $response = $this->actingAs($this->buyer)->post(route('buyer.orders.store'), validOrder(['qty_kg' => '8000,5']));

        $order = Order::sole();
        $response->assertRedirect(route('buyer.orders.show', $order))->assertSessionHas('success');
        expect($order->status)->toBe(OrderStatus::MenungguPenawaran)
            ->and($order->customer_id)->toBe($this->customer->id)
            ->and($order->created_by)->toBe($this->buyer->id)
            ->and($order->qty_kg)->toBe('8000.50')
            ->and($order->destination_regency)->toBe('Bangli')
            ->and(app(StockService::class)->available())->toBe('20000.00');
    });

    it('T6.5 renders the quantity as a decimal text field, so "8.000" and "1.250,5" can be typed', function () {
        $html = $this->actingAs($this->buyer)->get(route('buyer.orders.create'))->assertOk()->getContent();

        preg_match('/<input\s+id="qty_kg"[^>]*>/', $html, $m);

        expect($m[0] ?? '')->toContain('type="text"')
            ->toContain('inputmode="decimal"')
            ->not->toContain('min=')
            ->not->toContain('step=');
    });

    it('T6.5 shows one message for a quantity that is not a number', function () {
        $this->actingAs($this->buyer)->post(route('buyer.orders.store'), validOrder(['qty_kg' => 'abc']))
            ->assertSessionHasErrors(['qty_kg' => 'Jumlah harus berupa angka dalam kg.']);

        expect(session('errors')->getBag('default')->get('qty_kg'))->toHaveCount(1);
    });

    it('reads a quantity typed with thousand dots or a decimal comma', function (string $typed, string $stored) {
        $this->actingAs($this->buyer)->post(route('buyer.orders.store'), validOrder(['qty_kg' => $typed]))
            ->assertSessionHasNoErrors();

        expect(Order::sole()->qty_kg)->toBe($stored);
    })->with([
        'titik ribuan' => ['8.000', '8000.00'],
        'ribuan dan koma' => ['1.250,5', '1250.50'],
        'dua titik ribuan' => ['1.000.000', '1000000.00'],
        'polos' => ['8000', '8000.00'],
        'koma desimal' => ['8000,5', '8000.50'],
        'titik desimal' => ['8000.5', '8000.50'],
    ]);

    it('still refuses grouped numbers that are too large or too precise', function (string $typed) {
        $this->actingAs($this->buyer)->post(route('buyer.orders.store'), validOrder(['qty_kg' => $typed]))
            ->assertSessionHasErrors('qty_kg');

        expect(Order::count())->toBe(0);
    })->with(['1.250.500,5', '8.000,125']);

    it('BB-06 rejects a zero, negative or text quantity', function (mixed $qty) {
        $this->actingAs($this->buyer)
            ->from(route('buyer.orders.create'))
            ->post(route('buyer.orders.store'), validOrder(['qty_kg' => $qty]))
            ->assertRedirect(route('buyer.orders.create'))
            ->assertSessionHasErrors('qty_kg');

        expect(Order::count())->toBe(0);
    })->with(['nol' => '0', 'negatif' => '-500', 'teks' => 'delapan ton', 'kosong' => '', 'tiga desimal' => '10,125']);

    it('shows the quantity error in Indonesian', function () {
        $this->actingAs($this->buyer)
            ->post(route('buyer.orders.store'), validOrder(['qty_kg' => '0']))
            ->assertSessionHasErrors(['qty_kg' => 'Jumlah harus lebih dari 0 kg.']);
    });

    it('rejects a regency outside Settings, a missing address and a past date', function () {
        $this->actingAs($this->buyer)
            ->post(route('buyer.orders.store'), validOrder([
                'destination_regency' => 'Badung',
                'destination_address' => '',
                'requested_date' => now()->subDay()->toDateString(),
            ]))
            ->assertSessionHasErrors(['destination_regency', 'destination_address', 'requested_date']);

        expect(Order::count())->toBe(0);
    });

    it('sends a buyer without a customer profile to complete it first', function () {
        $bare = User::factory()->create();

        $this->actingAs($bare)->get(route('buyer.orders.create'))->assertOk()->assertSee('Lengkapi profil');
        $this->actingAs($bare)->post(route('buyer.orders.store'), validOrder())->assertRedirect(route('profile.edit'));

        expect(Order::count())->toBe(0);
    });
});

describe('index', function () {
    it('B-04 filters by status tab with counts', function () {
        $waiting = Order::factory()->for($this->customer)->menungguPenawaran()->create();
        $offered = Order::factory()->for($this->customer)->ditawarkan()->create();
        $approved = Order::factory()->for($this->customer)->disetujui()->create();
        $scheduled = Order::factory()->for($this->customer)->dijadwalkan()->create();
        $shipping = Order::factory()->for($this->customer)->dalamPengiriman()->create();
        $done = Order::factory()->for($this->customer)->selesai()->create();
        $rejected = Order::factory()->for($this->customer)->ditolakPembeli()->create();
        $cancelled = Order::factory()->for($this->customer)->dibatalkan()->create();

        $this->actingAs($this->buyer);

        $this->get(route('buyer.orders.index'))
            ->assertSeeInOrder(['Semua', '8', 'Menunggu penawaran', '1', 'Perlu respons', '1', 'Diproses', '2', 'Dikirim', '1', 'Selesai', '1', 'Ditolak/Batal', '2'])
            ->assertSee($waiting->code)->assertSee($cancelled->code);

        $this->get(route('buyer.orders.index', ['status' => 'perlu-respons']))
            ->assertSee($offered->code)->assertSee('Perlu respons Anda')->assertDontSee($waiting->code);

        $this->get(route('buyer.orders.index', ['status' => 'diproses']))
            ->assertSee($approved->code)->assertSee($scheduled->code)->assertDontSee($shipping->code);

        $this->get(route('buyer.orders.index', ['status' => 'batal']))
            ->assertSee($rejected->code)->assertSee($cancelled->code)->assertDontSee($done->code);

        // An unknown tab falls back to all orders.
        $this->get(route('buyer.orders.index', ['status' => 'xyz']))->assertOk()->assertSee($done->code);
    });

    it('shows a total only once there is a deal price', function () {
        Order::factory()->for($this->customer)->disetujui('5200')->create(['qty_kg' => '1000']);
        $offered = Order::factory()->for($this->customer)->ditawarkan()->create(['qty_kg' => '2000']);
        PriceOffer::factory()->for($offered)->price('5900')->create();

        $this->actingAs($this->buyer)->get(route('buyer.orders.index'))
            ->assertSee('Rp 5.200.000')
            ->assertDontSee('Rp 11.800.000');
    });
});

describe('show', function () {
    it('shows no price before an offer exists', function () {
        $order = Order::factory()->for($this->customer)->create();

        $response = $this->actingAs($this->buyer)->get(route('buyer.orders.show', $order));

        $response->assertSee('Admin sedang menyiapkan penawaran harga');
        expect($response->getContent())->not->toContain('Rp '); // with the space: a random CSRF token may contain "Rp"
    });

    it('shows the deal price after acceptance', function () {
        $order = Order::factory()->for($this->customer)->disetujui('5250')->create(['qty_kg' => '2000']);

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $order))
            ->assertSee('Harga disepakati')
            ->assertSee('Rp 5.250')
            ->assertSee('Rp 10.500.000')
            ->assertDontSee('Batalkan pesanan');
    });
});

describe('cancel (B-09)', function () {
    it('cancels before acceptance, with an optional reason', function () {
        $order = Order::factory()->for($this->customer)->create();

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $order))->assertSee('Batalkan pesanan');

        $this->actingAs($this->buyer)
            ->post(route('buyer.orders.cancel', $order), ['cancel_reason' => 'Kebutuhan berubah'])
            ->assertRedirect(route('buyer.orders.show', $order))
            ->assertSessionHas('success');

        expect($order->refresh()->status)->toBe(OrderStatus::Dibatalkan)
            ->and($order->cancelled_by)->toBe($this->buyer->id)
            ->and($order->cancel_reason)->toBe('Kebutuhan berubah');

        $this->actingAs($this->buyer)->get(route('buyer.orders.show', $order))
            ->assertSee('Pesanan dibatalkan oleh Anda')
            ->assertDontSee('Batalkan pesanan');
    });

    it('refuses after acceptance with a flash message, not an error page', function () {
        $order = Order::factory()->for($this->customer)->disetujui()->create();

        $this->actingAs($this->buyer)
            ->post(route('buyer.orders.cancel', $order))
            ->assertRedirect(route('buyer.orders.show', $order))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'tidak dapat dibatalkan'));

        expect($order->refresh()->status)->toBe(OrderStatus::Disetujui);
    });
});

describe('OrderPolicy', function () {
    it('lets a buyer view, cancel and respond only on their own orders', function () {
        $mine = Order::factory()->for($this->customer)->create();
        $theirs = Order::factory()->for(Customer::factory()->withUser())->create();
        $admin = User::factory()->admin()->create();
        $noProfile = User::factory()->create();

        foreach (['view', 'cancel', 'respond'] as $ability) {
            expect($this->buyer->can($ability, $mine))->toBeTrue()
                ->and($this->buyer->can($ability, $theirs))->toBeFalse()
                ->and($noProfile->can($ability, $mine))->toBeFalse();
        }

        expect($admin->can('view', $mine))->toBeTrue()
            ->and($admin->can('cancel', $mine))->toBeTrue()
            ->and($admin->can('respond', $mine))->toBeFalse();
    });

    it('does not let an admin-created customer row be claimed by a buyer without a profile', function () {
        $phoneCustomer = Customer::factory()->create(['user_id' => null]);
        $order = Order::factory()->for($phoneCustomer)->create();

        expect(User::factory()->create()->can('view', $order))->toBeFalse();
    });
});
