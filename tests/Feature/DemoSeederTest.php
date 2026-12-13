<?php

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\ShipmentStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PriceOffer;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PaymentService;
use App\Services\StockService;
use App\Support\Settings;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

function withDemoEnv(?string $value): void
{
    foreach (['SEED_ADMIN_PASSWORD' => $value, 'SEED_DEMO_PASSWORD' => null] as $key => $v) {
        if ($v === null) {
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);
        } else {
            $_SERVER[$key] = $_ENV[$key] = $v;
            putenv("{$key}={$v}");
        }
    }
}

beforeEach(function () {
    $this->originalPassword = $_SERVER['SEED_ADMIN_PASSWORD'] ?? null;
    withDemoEnv('demo-password-123');
    $this->app['env'] = 'local';
    Storage::fake(PaymentService::PROOF_DISK); // the demo proof PNG
});

afterEach(function () {
    withDemoEnv($this->originalPassword);
});

function tableCounts(): array
{
    return collect([User::class, Customer::class, Vehicle::class, Driver::class, Order::class, PriceOffer::class,
        Shipment::class, ShipmentStatusLog::class, StockMovement::class, Payment::class])
        ->mapWithKeys(fn (string $model) => [$model => $model::count()])
        ->all();
}

it('seeds only the admin outside local: no test@example.com, no DATA DEMO rows', function () {
    $this->app['env'] = 'testing';

    $this->seed(DatabaseSeeder::class);

    expect(User::where('role', Role::Admin)->count())->toBe(1)
        ->and(User::count())->toBe(1)
        ->and(User::where('email', 'test@example.com')->exists())->toBeFalse()
        ->and(Customer::count())->toBe(0)
        ->and(Order::count())->toBe(0)
        ->and(Vehicle::where('notes', DemoSeeder::MARKER)->exists())->toBeFalse()
        ->and(StockMovement::count())->toBe(0);
});

it('seeds demo data with orders in every status', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Customer::count())->toBe(6)
        ->and(Vehicle::count())->toBe(3)
        ->and(Driver::count())->toBe(3)
        ->and(Order::pluck('status')->unique()->values()->all())->toEqualCanonicalizing(OrderStatus::cases())
        ->and(PriceOffer::pluck('status')->unique()->values()->all())
        ->toEqualCanonicalizing([OfferStatus::Pending, OfferStatus::Accepted, OfferStatus::Rejected, OfferStatus::Expired])
        ->and(Shipment::pluck('status')->unique()->values()->all())->toEqualCanonicalizing(ShipmentStatus::cases());

    $paymentStatuses = Order::whereNotNull('total_amount')->with('payments')->get()
        ->map(fn (Order $o) => PaymentStatus::fromAmounts(
            $o->payments->reduce(fn ($sum, Payment $p) => bcadd($sum, $p->amount, 2), '0'),
            $o->total_amount,
        ))->unique()->values()->all();

    expect($paymentStatuses)->toEqualCanonicalizing(PaymentStatus::cases())
        ->and(Settings::bankAccounts())->not->toBeEmpty();
});

it('is safe to run twice', function () {
    $this->seed(DatabaseSeeder::class);
    $before = tableCounts();

    $this->seed(DatabaseSeeder::class);

    expect(tableCounts())->toBe($before);
});

it('marks demo rows and uses made-up contact details', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Customer::where('notes', '!=', DemoSeeder::MARKER)->count())->toBe(0)
        ->and(Vehicle::where('notes', '!=', DemoSeeder::MARKER)->count())->toBe(0)
        ->and(Driver::where('notes', '!=', DemoSeeder::MARKER)->count())->toBe(0)
        ->and(Order::where('notes', '!=', DemoSeeder::MARKER)->count())->toBe(0)
        ->and(Payment::where('notes', '!=', DemoSeeder::MARKER)->count())->toBe(0)
        ->and(StockMovement::where('source_note', 'not like', DemoSeeder::MARKER.'%')->where('source_note', 'not like', 'Pengiriman %')->count())->toBe(0)
        ->and(Customer::pluck('phone')->every(fn ($p) => str_starts_with($p, '0800')))->toBeTrue()
        ->and(Driver::pluck('phone')->every(fn ($p) => str_starts_with($p, '0800')))->toBeTrue()
        ->and(User::where('role', Role::Pembeli)->pluck('email')->every(fn ($e) => str_ends_with($e, '@demo.test')))->toBeTrue();
});

it('keeps stock, prices and shipments consistent with the business rules', function () {
    $this->seed(DatabaseSeeder::class);
    $stock = app(StockService::class);

    expect($stock->summary())->toBe(['on_hand' => '59350.00', 'allocated' => '22500.00', 'available' => '36850.00']);

    foreach (Order::with('offers', 'shipment.stockMovement')->get() as $order) {
        expect($order->agreed_price_per_kg !== null)->toBe($order->status->hasDealPrice());

        if ($order->status->hasDealPrice()) {
            $accepted = $order->offers->firstWhere('status', OfferStatus::Accepted);
            expect($order->total_amount)->toBe(bcmul($order->qty_kg, $order->agreed_price_per_kg, 2))
                ->and($accepted->price_per_kg)->toBe($order->agreed_price_per_kg);
        }

        expect($order->offers->where('status', OfferStatus::Pending)->count())
            ->toBe($order->status === OrderStatus::Ditawarkan ? 1 : 0);

        if ($order->shipment) {
            expect($order->shipment->status->orderStatus())->toBe($order->status)
                ->and(bccomp($order->qty_kg, $order->shipment->vehicle->capacity_kg, 2))->toBeLessThanOrEqual(0)
                ->and($order->shipment->stockMovement !== null)->toBe($order->shipment->departed_at !== null);
        }
    }

    foreach ([Vehicle::class, Driver::class] as $model) {
        foreach ($model::all() as $row) {
            expect($row->shipments()->active()->count())->toBeLessThanOrEqual(1);
        }
    }

    foreach (Order::whereNotNull('total_amount')->with('payments')->get() as $order) {
        $paid = $order->payments->reduce(fn ($sum, Payment $p) => bcadd($sum, $p->amount, 2), '0');
        expect(bccomp($paid, $order->total_amount, 2))->toBeLessThanOrEqual(0);
    }
});

it('lets demo buyers log in with the seed password', function () {
    $this->seed(DatabaseSeeder::class);
    $this->app['env'] = 'testing'; // CSRF is skipped only while running unit tests

    $this->post('/login', ['email' => 'pembeli1@demo.test', 'password' => 'demo-password-123'])
        ->assertRedirect(route('buyer.dashboard', absolute: false));
});

it('stores one DATA DEMO transfer proof, which the owner and the admin can open', function () {
    $this->seed(DatabaseSeeder::class);
    $this->app['env'] = 'testing';

    $payment = Payment::whereNotNull('proof_path')->sole();
    $buyer = $payment->order->customer->user;

    expect($payment->notes)->toBe(DemoSeeder::MARKER)
        ->and($buyer->email)->toBe('pembeli2@demo.test');
    Storage::disk(PaymentService::PROOF_DISK)->assertExists($payment->proof_path);
    expect(substr(Storage::disk(PaymentService::PROOF_DISK)->get($payment->proof_path), 0, 8))->toBe("\x89PNG\r\n\x1a\n");

    $this->actingAs($buyer)->get(route('buyer.payments.proof', $payment))->assertOk()->assertHeader('content-type', 'image/png');
    $this->actingAs(User::where('role', Role::Admin)->first())->get(route('admin.payments.proof', $payment))->assertOk();
});
