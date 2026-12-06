<?php

use App\Exceptions\InsufficientStockException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OfferAcceptBlocked;
use App\Notifications\OfferAccepted;
use App\Notifications\OfferRejected;
use App\Notifications\OfferSent;
use App\Notifications\OrderCancelled;
use App\Notifications\OrderSubmitted;
use App\Services\OrderWorkflow;
use App\Services\StockService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->otherAdmin = User::factory()->admin()->create();
    $this->customer = Customer::factory()->withUser()->create();
    $this->buyer = $this->customer->user;
    $this->bystander = Customer::factory()->withUser()->create()->user;
    $this->workflow = app(OrderWorkflow::class);
    $this->everyone = fn () => [$this->admin, $this->otherAdmin, $this->buyer, $this->bystander];
});

/** Assert exactly $expected (and nobody else) got $class. */
function assertOnlyNotified(string $class, array $expected, array $everyone): void
{
    foreach ($everyone as $user) {
        in_array($user, $expected, true)
            ? Notification::assertSentTo($user, $class)
            : Notification::assertNotSentTo($user, $class);
    }
}

describe('who gets notified', function () {
    it('OrderSubmitted goes to every admin', function () {
        Notification::fake();
        $this->workflow->submit($this->customer, [
            'qty_kg' => '5000', 'destination_regency' => 'Bangli', 'destination_address' => 'Jl. Uji',
        ], $this->buyer);

        assertOnlyNotified(OrderSubmitted::class, [$this->admin, $this->otherAdmin], ($this->everyone)());
    });

    it('a phone order entered by an admin notifies only the other admins', function () {
        Notification::fake();
        $this->workflow->submit($this->customer, [
            'qty_kg' => '5000', 'destination_regency' => 'Bangli', 'destination_address' => 'Jl. Uji',
        ], $this->admin);

        assertOnlyNotified(OrderSubmitted::class, [$this->otherAdmin], ($this->everyone)());
    });

    it('BB-08 OfferSent goes to the order buyer only', function () {
        Notification::fake();
        $order = Order::factory()->for($this->customer)->create(['qty_kg' => '10000']);

        $this->workflow->sendOffer($order, '5600', $this->admin);

        assertOnlyNotified(OfferSent::class, [$this->buyer], ($this->everyone)());
        Notification::assertSentTo($this->buyer, OfferSent::class, function (OfferSent $n) use ($order) {
            $data = $n->toArray($this->buyer);

            return $data['order_id'] === $order->id
                && $data['route'] === 'buyer.orders.show'
                && str_contains($data['body'], 'Rp 5.600/kg, total Rp 56.000.000');
        });
    });

    it('sends nothing when the customer has no buyer account', function () {
        Notification::fake();
        $order = Order::factory()->for(Customer::factory()->create(['user_id' => null]))->create();

        $this->workflow->sendOffer($order, '5600', $this->admin);

        Notification::assertNothingSent();
    });

    it('OfferAccepted goes to every admin', function () {
        app(StockService::class)->recordIn('20000', today(), null, $this->admin);
        $offer = $this->workflow->sendOffer(Order::factory()->for($this->customer)->create(), '5600', $this->admin);
        Notification::fake();

        $this->workflow->accept($offer, $this->buyer);

        assertOnlyNotified(OfferAccepted::class, [$this->admin, $this->otherAdmin], ($this->everyone)());
        Notification::assertSentTo($this->admin, OfferAccepted::class, fn ($n) => $n->toArray($this->admin)['route'] === 'admin.orders.show');
    });

    it('OfferRejected goes to every admin, with the reason', function () {
        $offer = $this->workflow->sendOffer(Order::factory()->for($this->customer)->create(), '5600', $this->admin);
        Notification::fake();

        $this->workflow->reject($offer, $this->buyer, 'Terlalu mahal');

        assertOnlyNotified(OfferRejected::class, [$this->admin, $this->otherAdmin], ($this->everyone)());
        Notification::assertSentTo($this->admin, OfferRejected::class, fn ($n) => str_contains($n->toArray($this->admin)['body'], 'Alasan: Terlalu mahal'));
    });

    it('R3 tells every admin when an accept fails for lack of stock', function () {
        $offer = $this->workflow->sendOffer(Order::factory()->for($this->customer)->create(['qty_kg' => '10000']), '5600', $this->admin);
        Notification::fake();

        expect(fn () => $this->workflow->accept($offer, $this->buyer))->toThrow(InsufficientStockException::class);

        assertOnlyNotified(OfferAcceptBlocked::class, [$this->admin, $this->otherAdmin], ($this->everyone)());
        Notification::assertNotSentTo($this->admin, OfferAccepted::class);
    });

    it('sends one "Stok kurang" per offer until it is read, then notifies again', function () {
        $offer = $this->workflow->sendOffer(Order::factory()->for($this->customer)->create(['qty_kg' => '10000']), '5600', $this->admin);
        $fail = fn () => expect(fn () => $this->workflow->accept($offer, $this->buyer))->toThrow(InsufficientStockException::class);
        $blocked = fn (User $user) => $user->notifications()->where('type', OfferAcceptBlocked::class)->count();

        $fail();
        $fail();
        $fail();

        expect($blocked($this->admin))->toBe(1)
            ->and($blocked($this->otherAdmin))->toBe(1)
            ->and($blocked($this->buyer))->toBe(0)
            ->and($this->admin->notifications()->where('type', OfferAcceptBlocked::class)->first()->data['offer_id'])->toBe($offer->id);

        // One admin reads it; the next failure notifies that admin again, but not the other.
        $this->admin->unreadNotifications()->update(['read_at' => now()]);
        $fail();

        expect($blocked($this->admin))->toBe(2)
            ->and($blocked($this->otherAdmin))->toBe(1);
    });

    it('a "Stok kurang" for one offer does not hide one for another offer', function () {
        $first = $this->workflow->sendOffer(Order::factory()->for($this->customer)->create(['qty_kg' => '10000']), '5600', $this->admin);
        $second = $this->workflow->sendOffer(Order::factory()->for($this->customer)->create(['qty_kg' => '5000']), '5600', $this->admin);

        expect(fn () => $this->workflow->accept($first, $this->buyer))->toThrow(InsufficientStockException::class);
        expect(fn () => $this->workflow->accept($second, $this->buyer))->toThrow(InsufficientStockException::class);

        expect($this->admin->notifications()->where('type', OfferAcceptBlocked::class)->count())->toBe(2);
    });

    it('a buyer cancel notifies the admins; an admin cancel notifies the buyer', function () {
        Notification::fake();
        $first = Order::factory()->for($this->customer)->create();
        $this->workflow->cancelByBuyer($first, $this->buyer);
        assertOnlyNotified(OrderCancelled::class, [$this->admin, $this->otherAdmin], ($this->everyone)());

        Notification::fake();
        $second = Order::factory()->for($this->customer)->create();
        $this->workflow->cancelByAdmin($second, $this->admin, 'Stok habis');
        assertOnlyNotified(OrderCancelled::class, [$this->buyer], ($this->everyone)());
    });

    it('stores database notifications, never mail', function () {
        $order = Order::factory()->for($this->customer)->create();
        $this->workflow->sendOffer($order, '5600', $this->admin);

        expect($this->buyer->notifications()->count())->toBe(1)
            ->and($this->buyer->notifications()->first()->data['order_code'])->toBe($order->code)
            ->and((new OfferSent($order->offers()->first()))->via($this->buyer))->toBe(['database']);
    });
});

describe('bell and list page', function () {
    it('redirects a guest to login', function () {
        $this->get('/admin/notifikasi')->assertRedirect(route('login'));
        $this->get('/pembeli/notifikasi')->assertRedirect(route('login'));
    });

    it("returns 403 on the other role's list", function () {
        $this->actingAs($this->buyer)->get(route('admin.notifications.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('buyer.notifications.index'))->assertForbidden();
    });

    it('shows the list to each role', function () {
        $this->actingAs($this->buyer)->get(route('buyer.notifications.index'))->assertOk()->assertSee('Belum ada notifikasi');
        $this->actingAs($this->admin)->get(route('admin.notifications.index'))->assertOk()->assertSee('Belum ada notifikasi');
    });

    it('shows the unread count on the bell and lists the notification', function () {
        $order = Order::factory()->for($this->customer)->create();
        $this->workflow->sendOffer($order, '5600', $this->admin);

        $this->actingAs($this->buyer)->get(route('buyer.orders.index'))
            ->assertSee('aria-label="Notifikasi, 1 belum dibaca"', false)
            ->assertSee(route('buyer.notifications.index'));

        $this->actingAs($this->buyer)->get(route('buyer.notifications.index'))
            ->assertSee('Penawaran harga untuk '.$order->code)
            ->assertSee('1 belum dibaca.')
            ->assertSee('Baru');
    });

    it('marks one as read and opens the order', function () {
        $order = Order::factory()->for($this->customer)->create();
        $this->workflow->sendOffer($order, '5600', $this->admin);
        $notification = $this->buyer->notifications()->first();

        $this->actingAs($this->buyer)->post(route('buyer.notifications.read', $notification->id))
            ->assertRedirect(route('buyer.orders.show', $order));

        expect($notification->refresh()->read_at)->not->toBeNull();
        $this->actingAs($this->buyer)->get(route('buyer.orders.index'))->assertSee('aria-label="Notifikasi"', false);
    });

    it('marks all as read', function () {
        $this->workflow->submit($this->customer, ['qty_kg' => '1000', 'destination_regency' => 'Bangli', 'destination_address' => 'x'], $this->buyer);
        $this->workflow->submit($this->customer, ['qty_kg' => '2000', 'destination_regency' => 'Bangli', 'destination_address' => 'y'], $this->buyer);
        expect($this->admin->unreadNotifications()->count())->toBe(2);

        $this->actingAs($this->admin)->post(route('admin.notifications.read-all'))->assertSessionHas('success');

        expect($this->admin->unreadNotifications()->count())->toBe(0)
            ->and($this->otherAdmin->unreadNotifications()->count())->toBe(2);
    });

    it("cannot open another user's notification", function () {
        $this->workflow->sendOffer(Order::factory()->for($this->customer)->create(), '5600', $this->admin);
        $notification = $this->buyer->notifications()->first();

        $this->actingAs($this->bystander)->post(route('buyer.notifications.read', $notification->id))->assertNotFound();

        expect($notification->refresh()->read_at)->toBeNull();
    });
});
