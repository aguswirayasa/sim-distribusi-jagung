<?php

use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\ShipmentStatus;
use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PriceOffer;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShipmentStatusLog;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;

it('creates every table and column later milestones rely on', function () {
    $expected = [
        'customers' => ['user_id', 'name', 'business_name', 'phone', 'regency', 'address', 'notes'],
        'vehicles' => ['plate_number', 'type', 'capacity_kg', 'is_active'],
        'drivers' => ['name', 'phone', 'license_number', 'is_active'],
        'orders' => ['code', 'customer_id', 'qty_kg', 'destination_regency', 'destination_address', 'requested_date',
            'status', 'agreed_price_per_kg', 'total_amount', 'approved_at', 'completed_at', 'cancelled_at',
            'cancelled_by', 'cancel_reason', 'created_by', 'notes'],
        'price_offers' => ['order_id', 'price_per_kg', 'total_amount', 'valid_until', 'status', 'admin_note',
            'reject_reason', 'responded_at', 'offered_by'],
        'stock_movements' => ['type', 'qty_kg', 'moved_at', 'source_note', 'shipment_id', 'recorded_by'],
        'shipments' => ['code', 'order_id', 'vehicle_id', 'driver_id', 'scheduled_date', 'status', 'departed_at',
            'delivered_at', 'cancelled_at', 'notes', 'scheduled_by'],
        'shipment_status_logs' => ['shipment_id', 'status', 'changed_by', 'changed_at', 'note'],
        'payments' => ['order_id', 'paid_at', 'amount', 'bank_name', 'reference_no', 'proof_path', 'notes', 'recorded_by'],
        'settings' => ['key', 'value'],
        'notifications' => ['id', 'type', 'notifiable_type', 'notifiable_id', 'data', 'read_at'],
        'locks' => ['name'],
    ];

    foreach ($expected as $table => $columns) {
        expect(Schema::hasColumns($table, $columns))->toBeTrue("{$table} is missing a column");
    }
});

it('builds a full order → offer → shipment → payment chain from factories', function () {
    $customer = Customer::factory()->withUser()->create();
    $order = Order::factory()->for($customer)->selesai()->qty(8000)->create();
    $rejected = PriceOffer::factory()->for($order)->price('5400.00')->rejected()->create();
    $accepted = PriceOffer::factory()->for($order)->price('5200.00')->accepted()->create();
    $shipment = Shipment::factory()->for($order)->selesai()->create();
    ShipmentStatusLog::factory()->for($shipment)->status(ShipmentStatus::Dijadwalkan)->create();
    ShipmentStatusLog::factory()->for($shipment)->status(ShipmentStatus::DalamPengiriman)->create();
    ShipmentStatusLog::factory()->for($shipment)->status(ShipmentStatus::Selesai)->create();
    StockMovement::factory()->outFor($shipment)->create();
    Payment::factory()->for($order)->amount('20000000.00')->create();
    Payment::factory()->for($order)->amount('21600000.00')->create();

    $order->refresh();

    expect($customer->user->customer->is($customer))->toBeTrue()
        ->and($order->customer->is($customer))->toBeTrue()
        ->and($order->status)->toBe(OrderStatus::Selesai)
        ->and($order->total_amount)->toBe('41600000.00')
        ->and($accepted->total_amount)->toBe('41600000.00')
        ->and($rejected->total_amount)->toBe('43200000.00')
        ->and($order->offers->pluck('id')->all())->toBe([$accepted->id, $rejected->id])
        ->and($order->latestOffer->is($accepted))->toBeTrue()
        ->and($order->openOffer)->toBeNull()
        ->and($order->shipment->is($shipment))->toBeTrue()
        ->and($shipment->vehicle)->toBeInstanceOf(Vehicle::class)
        ->and($shipment->driver)->toBeInstanceOf(Driver::class)
        ->and($shipment->statusLogs->pluck('status')->all())->toBe(ShipmentStatus::cases())
        ->and($shipment->stockMovement->type)->toBe(StockMovementType::Out)
        ->and($shipment->stockMovement->qty_kg)->toBe('8000.00')
        ->and($order->payments)->toHaveCount(2);

    $paid = $order->payments->reduce(fn (string $sum, Payment $p) => bcadd($sum, $p->amount, 2), '0');
    expect(PaymentStatus::fromAmounts($paid, $order->total_amount))->toBe(PaymentStatus::Lunas);
});

it('builds orders in every status with consistent columns', function (OrderStatus $status) {
    $order = Order::factory()->status($status)->create()->refresh();

    expect($order->status)->toBe($status)
        ->and($order->agreed_price_per_kg !== null)->toBe($status->hasDealPrice())
        ->and($order->approved_at !== null)->toBe($status->hasDealPrice())
        ->and($order->cancelled_at !== null)->toBe($status === OrderStatus::Dibatalkan)
        ->and($order->completed_at !== null)->toBe($status === OrderStatus::Selesai);
})->with(OrderStatus::cases());

it('creates shipments with an order in the matching status', function (string $state, OrderStatus $orderStatus) {
    $shipment = Shipment::factory()->{$state}()->create();

    expect($shipment->order->status)->toBe($orderStatus);
})->with([
    ['dijadwalkan', OrderStatus::Dijadwalkan],
    ['dalamPengiriman', OrderStatus::DalamPengiriman],
    ['selesai', OrderStatus::Selesai],
    ['cancelled', OrderStatus::Dibatalkan],
]);

it('gives orders and shipments monthly sequential codes', function () {
    $this->travelTo(now()->setDate(2026, 12, 10));

    $first = Order::factory()->create();
    $second = Order::factory()->create();
    $shipment = Shipment::factory()->create();

    expect($first->code)->toBe('ORD-2612-0001')
        ->and($second->code)->toBe('ORD-2612-0002')
        ->and($shipment->order->code)->toBe('ORD-2612-0003')
        ->and($shipment->code)->toBe('KRM-2612-0001');

    $this->travelTo(now()->setDate(2027, 1, 2));

    expect(Order::factory()->create()->code)->toBe('ORD-2701-0001');
});

it('keeps a code that was set explicitly', function () {
    $order = Order::factory()->create(['code' => 'ORD-2611-0042']);

    expect($order->code)->toBe('ORD-2611-0042')
        ->and(Order::factory()->create(['created_at' => now()->setDate(2026, 11, 20)])->code)->toBe('ORD-2611-0043');
});

it('casts weights and money to decimal strings', function () {
    $order = Order::factory()->disetujui('5150.50')->qty(1234.5)->create()->refresh();
    $vehicle = Vehicle::factory()->capacity(8000)->create()->refresh();

    expect($order->qty_kg)->toBe('1234.50')
        ->and($order->agreed_price_per_kg)->toBe('5150.50')
        ->and($order->total_amount)->toBe('6358292.25')
        ->and($vehicle->capacity_kg)->toBe('8000.00');
});

it('scopes orders to one customer', function () {
    [$mine, $theirs] = Customer::factory()->count(2)->create();
    Order::factory()->for($mine)->count(2)->create();
    Order::factory()->for($theirs)->create();

    expect(Order::forCustomer($mine)->count())->toBe(2)
        ->and(Order::forCustomer($theirs->id)->count())->toBe(1)
        ->and(Order::forCustomer(null)->count())->toBe(0);
});

it('scopes allocated orders to Disetujui and Dijadwalkan (R1)', function () {
    foreach (OrderStatus::cases() as $status) {
        Order::factory()->status($status)->create();
    }

    expect(Order::allocated()->pluck('status')->all())
        ->toEqualCanonicalizing([OrderStatus::Disetujui, OrderStatus::Dijadwalkan])
        ->and(Order::inStatus([OrderStatus::Selesai, OrderStatus::Dibatalkan])->count())->toBe(2);
});

it('scopes active shipments and available vehicles and drivers (R4)', function () {
    $scheduled = Shipment::factory()->create();
    $onTheRoad = Shipment::factory()->dalamPengiriman()->create();
    $done = Shipment::factory()->selesai()->create();
    $cancelled = Shipment::factory()->cancelled()->create();
    $idleVehicle = Vehicle::factory()->create();
    Vehicle::factory()->inactive()->create();
    $idleDriver = Driver::factory()->create();

    expect(Shipment::active()->pluck('id')->all())->toEqualCanonicalizing([$scheduled->id, $onTheRoad->id])
        ->and(Vehicle::available()->pluck('id')->all())
        ->toEqualCanonicalizing([$done->vehicle_id, $cancelled->vehicle_id, $idleVehicle->id])
        ->and(Driver::available()->pluck('id')->all())
        ->toEqualCanonicalizing([$done->driver_id, $cancelled->driver_id, $idleDriver->id]);
});

it('finds the single open offer and offers past their validity', function () {
    $order = Order::factory()->ditawarkan()->create();
    PriceOffer::factory()->for($order)->superseded()->create();
    $open = PriceOffer::factory()->for($order)->create(['valid_until' => now()->subDay()->toDateString()]);

    expect($order->openOffer->is($open))->toBeTrue()
        ->and($open->isPastValidity())->toBeTrue()
        ->and(PriceOffer::expiredBy()->pluck('id')->all())->toBe([$open->id])
        ->and(PriceOffer::open()->count())->toBe(1)
        ->and($open->status)->toBe(OfferStatus::Pending);
});

it('restricts deleting rows that others still reference', function () {
    $order = Order::factory()->create();

    expect(fn () => $order->customer->delete())->toThrow(QueryException::class);
});

it('links a buyer user to their customer profile', function () {
    $customer = Customer::factory()->withUser()->create();
    $admin = User::factory()->admin()->create();

    expect($customer->user->customer->is($customer))->toBeTrue()
        ->and($customer->user->role)->toBe(Role::Pembeli)
        ->and($admin->customer)->toBeNull();
});

it('stores JSON setting values', function () {
    Setting::factory()->create(['key' => 'regencies', 'value' => ['Bangli', 'Tabanan']]);

    expect(Setting::where('key', 'regencies')->first()->value)->toBe(['Bangli', 'Tabanan']);
});

it('renders an order status chip for the buyer through x-chip', function () {
    $html = Blade::render('<x-chip :status="$s" :for="$r" />', ['s' => OrderStatus::Ditawarkan, 'r' => Role::Pembeli]);
    $admin = Blade::render('<x-chip :status="$s" />', ['s' => OrderStatus::Ditawarkan]);

    expect($html)->toContain('chip-attention')->toContain('Ditawarkan')
        ->and($admin)->toContain('chip-neutral');
});
