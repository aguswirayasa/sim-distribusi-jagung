<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OrderWorkflow;
use App\Services\PaymentService;
use App\Services\ShipmentService;
use App\Services\StockService;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Bootstrap\RegisterFacades;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\Bootstrap\SetRequestForConsole;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

it('BB-01 sends an admin to the admin dashboard after login', function () {
    $admin = User::factory()->admin()->create();

    $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('admin.dashboard', absolute: false));

    $this->assertAuthenticatedAs($admin);
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Dasbor');
});

it('sends a buyer to the buyer dashboard after login', function () {
    $buyer = User::factory()->create();

    $this->post('/login', ['email' => $buyer->email, 'password' => 'password'])
        ->assertRedirect(route('buyer.dashboard', absolute: false));

    $this->get(route('buyer.dashboard'))->assertOk();
});

it('BB-02 rejects a wrong password with an Indonesian message', function () {
    $admin = User::factory()->admin()->create();

    $this->from('/login')
        ->post('/login', ['email' => $admin->email, 'password' => 'salah-sandi'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);

    $this->assertGuest();
});

it('BB-03 returns 403 when a buyer opens an admin page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

it('returns 403 when an admin opens a buyer page', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('buyer.dashboard'))
        ->assertForbidden();
});

it('redirects guests to login from both dashboards', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with(['admin.dashboard', 'buyer.dashboard']);

it('sends /dashboard to the role dashboard', function (Role $role, string $route) {
    $this->actingAs(User::factory()->state(['role' => $role])->create())
        ->get('/dashboard')
        ->assertRedirect(route($route, absolute: false));
})->with([
    [Role::Admin, 'admin.dashboard'],
    [Role::Pembeli, 'buyer.dashboard'],
]);

it('sends a signed-in user away from the login page to their dashboard', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/login')
        ->assertRedirect(route('admin.dashboard', absolute: false));
});

it('gives a registered user the pembeli role, even if the form asks for admin', function () {
    $this->post('/register', [
        'name' => 'Pembeli Contoh',
        'email' => 'pembeli@contoh.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'phone' => '081234567890',
        'regency' => 'Bangli',
        'address' => 'Jl. Contoh No. 1',
        'role' => 'admin',
    ])->assertRedirect(route('buyer.dashboard', absolute: false));

    expect(User::where('email', 'pembeli@contoh.test')->sole()->role)->toBe(Role::Pembeli);
});

/** Set an env var the way dotenv does, so env() sees it whatever .env holds. */
function setSeedEnv(string $key, ?string $value): void
{
    if ($value === null) {
        unset($_SERVER[$key], $_ENV[$key]);
        putenv($key);

        return;
    }

    $_SERVER[$key] = $_ENV[$key] = $value;
    putenv("{$key}={$value}");
}

describe('AdminSeeder', function () {
    beforeEach(function () {
        $this->originalSeedEnv = [
            'SEED_ADMIN_PASSWORD' => $_SERVER['SEED_ADMIN_PASSWORD'] ?? null,
            'SEED_ADMIN_EMAIL' => $_SERVER['SEED_ADMIN_EMAIL'] ?? null,
        ];
    });

    afterEach(function () {
        foreach ($this->originalSeedEnv as $key => $value) {
            setSeedEnv($key, $value);
        }
    });

    it('fails loudly when SEED_ADMIN_PASSWORD is empty', function () {
        setSeedEnv('SEED_ADMIN_PASSWORD', '');

        $this->seed(AdminSeeder::class);
    })->throws(RuntimeException::class, 'SEED_ADMIN_PASSWORD is empty');

    it('refuses a short password', function () {
        setSeedEnv('SEED_ADMIN_PASSWORD', 'short');

        $this->seed(AdminSeeder::class);
    })->throws(RuntimeException::class, 'at least 8');

    it('creates an admin who can log in, and is safe to re-run', function () {
        setSeedEnv('SEED_ADMIN_PASSWORD', 'rahasia-panjang');
        setSeedEnv('SEED_ADMIN_EMAIL', 'pemilik@udprasetya.test');

        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'pemilik@udprasetya.test')->sole();
        expect($admin->role)->toBe(Role::Admin);

        $this->post('/login', ['email' => $admin->email, 'password' => 'rahasia-panjang'])
            ->assertRedirect(route('admin.dashboard', absolute: false));
    });
});

describe('intended URL after login', function () {
    it('sends a buyer who first opened an admin page to the buyer dashboard', function () {
        $buyer = User::factory()->create();

        $this->get('/admin/dashboard')->assertRedirect(route('login'));

        $this->post('/login', ['email' => $buyer->email, 'password' => 'password'])
            ->assertRedirect(route('buyer.dashboard', absolute: false));

        expect(session()->has('url.intended'))->toBeFalse();
    });

    it('sends an admin whose intended URL is a buyer page to the admin dashboard', function () {
        $admin = User::factory()->admin()->create();

        $this->withSession(['url.intended' => url('/pembeli/pesanan/5')])
            ->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard', absolute: false));
    });

    it('still follows an intended admin page for an admin', function () {
        $admin = User::factory()->admin()->create();

        $this->withSession(['url.intended' => url('/admin/kendaraan')])
            ->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(url('/admin/kendaraan'));
    });

    it('still follows an intended buyer page for a buyer', function () {
        $buyer = User::factory()->create();

        $this->withSession(['url.intended' => url('/pembeli/pesanan')])
            ->post('/login', ['email' => $buyer->email, 'password' => 'password'])
            ->assertRedirect(url('/pembeli/pesanan'));
    });

    it('does not treat a path that only starts with the same letters as the other area', function () {
        $buyer = User::factory()->create();

        $this->withSession(['url.intended' => url('/administrasi')])
            ->post('/login', ['email' => $buyer->email, 'password' => 'password'])
            ->assertRedirect(url('/administrasi'));
    });
});

/*
|--------------------------------------------------------------------------
| T6.3 Access-control sweep over every named route
|--------------------------------------------------------------------------
|
| The route list is read from a freshly booted app when the tests are
| collected, so a route added later is swept without editing this file.
| Every named route must fall into exactly one bucket below; the guard test
| fails for a route nobody classified.
|
|   admin.*  → only an admin (role:admin)
|   buyer.*  → only a buyer (role:pembeli)
|   shared   → any signed-in user (dashboard redirect, profile, password, logout)
|   public   → anyone (the landing page; tested in LandingPageTest)
|
| Deliberately left out of the role checks, with the reason:
|   login, register, password.request|email|reset|store
|       guest-only Breeze pages; a signed-in user is sent home (tested above
|       and in tests/Feature/Auth).
|   verification.notice|verify|send, password.confirm
|       Breeze scaffolding that nothing links to: User does not implement
|       MustVerifyEmail. They still sit behind `auth`, which the guest sweep
|       checks.
|   storage.local, storage.local.upload
|       Laravel's local-disk file routes. They answer only signed URLs, which
|       the app never generates; payment proofs go through the proof routes
|       and PaymentPolicy. Tested below.
|   dev.components (/_components)
|       the component gallery, registered only when APP_ENV=local. Tested
|       below that it does not exist here.
|   /up (unnamed)
|       the health check; public by design. Tested below.
*/

const ACCESS_SHARED_ROUTES = ['dashboard', 'profile.edit', 'profile.update', 'profile.destroy', 'password.update', 'logout'];

const ACCESS_PUBLIC_ROUTES = ['home'];

const ACCESS_EXCLUDED_ROUTES = [
    'login', 'register', 'password.request', 'password.email', 'password.reset', 'password.store',
    'verification.notice', 'verification.verify', 'verification.send', 'password.confirm',
    'storage.local', 'storage.local.upload',
    'dev.components',
];

/** Route parameters that name one buyer's data: a buyer must never reach another buyer's. */
const ACCESS_OWNED_PARAMETERS = ['order', 'shipment', 'payment', 'offer', 'notification'];

/**
 * Every named route of the app, as plain data: read once from a separately
 * booted application, because datasets are built before a test's app exists.
 *
 * @return array<string, array{name: string, method: string, uri: string, params: list<string>, middleware: list<string>}>
 */
function sweptRoutes(): array
{
    static $routes;

    return $routes ??= (function () {
        $app = require __DIR__.'/../../bootstrap/app.php';
        // The console kernel's bootstrappers minus HandleExceptions, whose error
        // handlers would outlive this app and make every test "risky".
        $app->bootstrapWith([
            LoadEnvironmentVariables::class,
            LoadConfiguration::class,
            RegisterFacades::class,
            SetRequestForConsole::class,
            RegisterProviders::class,
            BootProviders::class,
        ]);

        $list = [];
        foreach ($app['router']->getRoutes()->getRoutes() as $route) {
            if (! $route->getName()) {
                continue;
            }
            $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
            $list[$route->getName()] = [
                'name' => $route->getName(),
                'method' => $method,
                'uri' => $route->uri(),
                'params' => $route->parameterNames(),
                'middleware' => $route->gatherMiddleware(),
            ];
        }
        ksort($list);

        return $list;
    })();
}

/** @return array<string, array{0: array}> dataset rows keyed "METHOD uri (name)" */
function routeRows(callable $filter): array
{
    return collect(sweptRoutes())
        ->filter($filter)
        ->mapWithKeys(fn (array $r) => ["{$r['method']} /{$r['uri']} ({$r['name']})" => [$r]])
        ->all();
}

function isAdminRoute(array $r): bool
{
    return str_starts_with($r['name'], 'admin.');
}

function isBuyerRoute(array $r): bool
{
    return str_starts_with($r['name'], 'buyer.');
}

function isSharedRoute(array $r): bool
{
    return in_array($r['name'], ACCESS_SHARED_ROUTES, true);
}

/**
 * One buyer (A) with an open offer and a scheduled, part-paid order with a
 * proof; a second buyer (B) with an order of their own; notifications for
 * A and for the admin. Built with the real services, as the app would.
 */
function accessFixture(): object
{
    Storage::fake(PaymentService::PROOF_DISK);

    $f = new stdClass;
    $f->admin = User::factory()->admin()->create();
    app(StockService::class)->recordIn('100000', today(), null, $f->admin);

    $workflow = app(OrderWorkflow::class);
    $order = fn (Customer $c, string $kg) => $workflow->submit($c, ['qty_kg' => $kg, 'destination_regency' => 'Bangli', 'destination_address' => 'Jl. Contoh'], $c->user);

    $f->a = Customer::factory()->withUser()->create();
    $f->b = Customer::factory()->withUser()->create();

    $f->offerOrder = $order($f->a, '3000');
    $f->offer = $workflow->sendOffer($f->offerOrder, '5000', $f->admin);

    $f->order = $order($f->a, '5000');
    $workflow->accept($workflow->sendOffer($f->order, '5000', $f->admin), $f->a->user);
    $f->vehicle = Vehicle::factory()->capacity('10000')->create();
    $f->driver = Driver::factory()->create();
    $f->shipment = app(ShipmentService::class)->schedule($f->order->refresh(), $f->vehicle, $f->driver, today(), $f->admin);
    $f->payment = app(PaymentService::class)->record($f->order->refresh(), '1000000', today(), 'Bank Contoh', 'TRF-1', $f->admin, UploadedFile::fake()->image('bukti.png'));

    $f->approved = $order($f->a, '2000');
    $workflow->accept($workflow->sendOffer($f->approved, '5000', $f->admin), $f->a->user);

    $f->bOrder = $order($f->b, '1000');

    $f->notificationOf = fn (User $user) => $user->notifications()->firstOrFail()->id;

    return $f;
}

/** The URL of a route with the fixture's records in its parameters; the notification belongs to $as. */
function sweepUrl(array $r, object $f, User $as): string
{
    $values = [
        'order' => $f->order,
        'shipment' => $f->shipment,
        'payment' => $f->payment,
        'offer' => $f->offer,
        'customer' => $f->a,
        'vehicle' => $f->vehicle,
        'driver' => $f->driver,
        'notification' => fn () => ($f->notificationOf)($as),
        // Breeze's email verification link (behind auth; only the guest sweep reaches it).
        'id' => $as->id,
        'hash' => sha1($as->email),
    ];

    $params = [];
    foreach ($r['params'] as $name) {
        if (! array_key_exists($name, $values)) {
            throw new LogicException("No fixture value for route parameter {{$name}} of {$r['name']}: add one to sweepUrl().");
        }
        $params[$name] = value($values[$name]);
    }

    // Pages that need a query to show anything: the schedule form opens for one approved order.
    $query = match ($r['name']) {
        'admin.shipments.create' => ['order' => $f->approved->id],
        default => [],
    };

    return route($r['name'], [...$params, ...$query]);
}

/** What a buyer must not be able to change on another buyer's data. */
function ownedState(): array
{
    return [
        'orders' => DB::table('orders')->orderBy('id')->get(['id', 'status', 'cancelled_at'])->toArray(),
        'offers' => DB::table('price_offers')->orderBy('id')->get(['id', 'status'])->toArray(),
        'shipments' => DB::table('shipments')->orderBy('id')->get(['id', 'status', 'cancelled_at'])->toArray(),
        'payments' => DB::table('payments')->orderBy('id')->pluck('id')->all(),
        'unread' => DB::table('notifications')->whereNull('read_at')->orderBy('id')->pluck('id')->all(),
    ];
}

describe('T6.3 every named route', function () {
    it('is classified: admin, buyer, shared, public or deliberately excluded', function () {
        $unclassified = collect(sweptRoutes())
            ->reject(fn ($r) => isAdminRoute($r) || isBuyerRoute($r) || isSharedRoute($r)
                || in_array($r['name'], [...ACCESS_PUBLIC_ROUTES, ...ACCESS_EXCLUDED_ROUTES], true))
            ->keys()->all();

        expect($unclassified)->toBe([])
            ->and(count(sweptRoutes()))->toBeGreaterThan(60);
    });

    it('puts every admin route behind auth + role:admin and every buyer route behind auth + role:pembeli', function () {
        foreach (sweptRoutes() as $r) {
            if (isAdminRoute($r)) {
                expect($r['middleware'])->toContain('auth', 'role:admin');
            }
            if (isBuyerRoute($r)) {
                expect($r['middleware'])->toContain('auth', 'role:pembeli');
            }
        }
    });

    it('redirects a guest to login', function (array $r) {
        $f = accessFixture();

        $this->call($r['method'], sweepUrl($r, $f, $f->a->user))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    })->with(fn () => routeRows(fn ($r) => in_array('auth', $r['middleware'], true)));

    it('BB-03 refuses the wrong role with 403', function (array $r) {
        $f = accessFixture();
        $as = isAdminRoute($r) ? $f->a->user : $f->admin;
        $before = ownedState();

        $this->actingAs($as)->call($r['method'], sweepUrl($r, $f, $as))->assertForbidden();

        expect(ownedState())->toEqual($before);
    })->with(fn () => routeRows(fn ($r) => isAdminRoute($r) || isBuyerRoute($r)));

    it('lets the right role in: 200 for a page or a file, 200/302 for an action, never a 4xx or 500', function (array $r) {
        $f = accessFixture();
        $users = isSharedRoute($r) ? [$f->admin, $f->a->user] : [isAdminRoute($r) ? $f->admin : $f->a->user];

        foreach ($users as $as) {
            $response = $this->actingAs($as)->call($r['method'], sweepUrl($r, $f, $as));

            // A signed-in admin may not delete their own account (PR #1 decision): 403 by design.
            if ($r['name'] === 'profile.destroy' && $as->isAdmin()) {
                $response->assertForbidden();

                continue;
            }

            $r['method'] === 'GET' && ! in_array($r['name'], ['dashboard'], true)
                ? $response->assertOk()
                : expect($response->getStatusCode())->toBeIn([200, 302], "{$r['name']} as {$as->role->value} gave {$response->getStatusCode()}");
        }
    })->with(fn () => routeRows(fn ($r) => isAdminRoute($r) || isBuyerRoute($r) || isSharedRoute($r)));

    it('never lets buyer B reach buyer A\'s order, shipment, payment, offer or notification', function (array $r) {
        $f = accessFixture();
        $before = ownedState();

        $response = $this->actingAs($f->b->user)->call($r['method'], sweepUrl($r, $f, $f->a->user));

        // Policies answer 403; a notification is looked up among the user's own rows, so another's is 404.
        expect($response->getStatusCode())->toBeIn([403, 404], "{$r['name']} let buyer B in with {$response->getStatusCode()}");

        $body = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : $response->getContent();
        expect($body)->not->toContain($f->order->code)
            ->and(ownedState())->toEqual($before);
    })->with(fn () => routeRows(fn ($r) => array_intersect($r['params'], ACCESS_OWNED_PARAMETERS) !== []));
});

describe('T6.3 routes left out of the sweep', function () {
    it('does not register the component gallery outside local', function () {
        expect(app()->environment('local'))->toBeFalse()
            ->and(Route::has('dev.components'))->toBeFalse();

        $this->actingAs(User::factory()->admin()->create())->get('/_components')->assertNotFound();
    });

    it('serves no payment proof through the unsigned local-disk route', function () {
        $f = accessFixture();
        $path = Payment::findOrFail($f->payment->id)->proof_path;
        expect($path)->not->toBeNull();

        foreach ([null, $f->b->user, $f->a->user, $f->admin] as $as) {
            ($as ? $this->actingAs($as) : $this)->get('/storage/'.$path)
                ->assertStatus(403);
        }
    });

    it('answers the health check at /up', function () {
        $this->get('/up')->assertOk();
    });
});
