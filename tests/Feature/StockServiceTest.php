<?php

use App\Enums\OrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\DomainRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->stock = app(StockService::class);
    $this->admin = User::factory()->admin()->create();
});

function stockFigures(): array
{
    $s = app(StockService::class);

    return [$s->onHand(), $s->allocated(), $s->available()];
}

it('starts at zero', function () {
    expect(stockFigures())->toBe(['0.00', '0.00', '0.00']);
});

it('BB-12 raises on hand and available when stock comes in', function () {
    $movement = $this->stock->recordIn('12500.50', '2026-12-07', 'Beli dari petani, Desa Menini', $this->admin);

    expect($movement->type)->toBe(StockMovementType::In)
        ->and($movement->qty_kg)->toBe('12500.50')
        ->and($movement->moved_at->toDateString())->toBe('2026-12-07')
        ->and($movement->recorded_by)->toBe($this->admin->id)
        ->and(stockFigures())->toBe(['12500.50', '0.00', '12500.50']);

    $this->stock->recordIn(1000, now(), null, $this->admin);

    expect($this->stock->onHand())->toBe('13500.50');
});

it('refuses stock in of zero, negative or malformed quantities', function (mixed $qty, string $exception) {
    expect(fn () => $this->stock->recordIn($qty, now(), null, $this->admin))->toThrow($exception);
    expect(StockMovement::count())->toBe(0);
})->with([
    'zero' => [0, DomainRuleException::class],
    'negative' => ['-5', DomainRuleException::class],
    'text' => ['abc', InvalidArgumentException::class],
    'three decimals' => ['1.005', InvalidArgumentException::class],
    'exponent' => ['1e3', InvalidArgumentException::class],
]);

it('sums decimals exactly', function () {
    foreach (['0.10', '0.20', '0.30', '1999999999.99'] as $qty) {
        $this->stock->recordIn($qty, now(), null, $this->admin);
    }

    expect($this->stock->onHand())->toBe('2000000000.59');
});

it('counts only Disetujui and Dijadwalkan orders as allocated (R1)', function () {
    $this->stock->recordIn(100000, now(), null, $this->admin);

    foreach (OrderStatus::cases() as $status) {
        Order::factory()->status($status)->qty(1000)->create();
    }

    expect(stockFigures())->toBe(['100000.00', '2000.00', '98000.00']);
});

it('BB-07 leaves available stock unchanged when an order is submitted', function () {
    $this->stock->recordIn(20000, now(), null, $this->admin);
    $before = stockFigures();

    Order::factory()->menungguPenawaran()->qty(5000)->create();

    expect(stockFigures())->toBe($before);
});

it('lowers on hand by the out row and stops counting the order as allocated', function () {
    $this->stock->recordIn(20000, now(), null, $this->admin);
    $shipment = Shipment::factory()->create();
    $shipment->order->forceFill(['qty_kg' => '6000.00'])->save();

    expect(stockFigures())->toBe(['20000.00', '6000.00', '14000.00']);

    DB::transaction(function () use ($shipment) {
        $this->stock->recordOutForShipment($shipment, $this->admin);
        $shipment->order->forceFill(['status' => OrderStatus::DalamPengiriman])->save();
    });

    expect(stockFigures())->toBe(['14000.00', '0.00', '14000.00']);
});

describe('assertAvailable', function () {
    it('passes when the quantity is available', function () {
        $this->stock->recordIn(10000, now(), null, $this->admin);
        Order::factory()->disetujui()->qty(4000)->create();

        DB::transaction(fn () => $this->stock->assertAvailable('6000.00'));
    })->throwsNoExceptions();

    it('BB-10 refuses a quantity above available stock', function () {
        $this->stock->recordIn(10000, now(), null, $this->admin);
        Order::factory()->dijadwalkan()->qty(4000)->create();

        DB::transaction(fn () => $this->stock->assertAvailable('6000.01'));
    })->throws(InsufficientStockException::class, 'Stok tersedia tidak mencukupi: dibutuhkan 6.000,01 kg, tersedia 6.000 kg.');

    it('refuses a zero quantity', function () {
        DB::transaction(fn () => $this->stock->assertAvailable(0));
    })->throws(DomainRuleException::class);

    it('lets the second of two accepts fail once the first is allocated', function () {
        $this->stock->recordIn(10000, now(), null, $this->admin);
        [$first, $second] = Order::factory()->ditawarkan()->qty(6000)->count(2)->create();

        $accept = fn (Order $order) => DB::transaction(function () use ($order) {
            $this->stock->assertAvailable($order->qty_kg);
            $order->forceFill(['status' => OrderStatus::Disetujui])->save();
        });

        $accept($first);

        expect(fn () => $accept($second))->toThrow(InsufficientStockException::class)
            ->and($second->fresh()->status)->toBe(OrderStatus::Ditawarkan)
            ->and($this->stock->available())->toBe('4000.00');
    });

    it('must run inside a transaction so the lock is held', function () {
        // RefreshDatabase wraps each test in a transaction; step out of it.
        DB::rollBack();

        try {
            expect(fn () => $this->stock->assertAvailable(1))->toThrow(LogicException::class);
        } finally {
            DB::beginTransaction();
        }
    });

    it('blocks a second connection on the stock lock until commit (MySQL)', function () {
        config(['database.connections.second' => config('database.connections.mysql')]);
        $other = DB::connection('second');
        $other->statement('SET SESSION innodb_lock_wait_timeout = 1');

        // The test transaction (RefreshDatabase) holds the lock after this call.
        $this->stock->recordIn(1000, now(), null, $this->admin);
        $this->stock->assertAvailable(500);

        $other->beginTransaction();

        try {
            expect(fn () => $other->table('locks')->where('name', 'stock')->lockForUpdate()->first())
                ->toThrow(QueryException::class, 'Lock wait timeout');
        } finally {
            $other->rollBack();
            $other->disconnect();
        }
    })->skip(fn () => DB::getDriverName() !== 'mysql', 'Row locks need MySQL; SQLite serialises the whole database.');
});

describe('recordAdjustment', function () {
    it('applies a signed correction', function () {
        $this->stock->recordIn(10000, now(), null, $this->admin);

        $down = $this->stock->recordAdjustment('-250.50', 'Susut timbangan', $this->admin);
        $this->stock->recordAdjustment(100, 'Hitung ulang', $this->admin);

        expect($down->type)->toBe(StockMovementType::Adjustment)
            ->and($down->qty_kg)->toBe('-250.50')
            ->and($down->signedQty())->toBe('-250.50')
            ->and($this->stock->onHand())->toBe('9849.50');
    });

    it('may bring on hand down to exactly the allocated qty', function () {
        $this->stock->recordIn(10000, now(), null, $this->admin);
        Order::factory()->disetujui()->qty(4000)->create();

        $this->stock->recordAdjustment(-6000, 'Rusak', $this->admin);

        expect(stockFigures())->toBe(['4000.00', '4000.00', '0.00']);
    });

    it('refuses to push on hand below allocated', function () {
        $this->stock->recordIn(10000, now(), null, $this->admin);
        Order::factory()->disetujui()->qty(4000)->create();

        expect(fn () => $this->stock->recordAdjustment('-6000.01', 'Rusak', $this->admin))
            ->toThrow(DomainRuleException::class, 'lebih kecil dari stok yang sudah dialokasikan (4.000 kg)')
            ->and(StockMovement::ofType(StockMovementType::Adjustment)->count())->toBe(0);
    });

    it('refuses to push on hand below zero', function () {
        $this->stock->recordIn(100, now(), null, $this->admin);

        $this->stock->recordAdjustment(-101, 'Rusak', $this->admin);
    })->throws(DomainRuleException::class);

    it('refuses a zero adjustment', function () {
        $this->stock->recordAdjustment('0.00', 'Tidak ada', $this->admin);
    })->throws(DomainRuleException::class, 'tidak boleh nol');
});

describe('recordOutForShipment', function () {
    it('writes one out row for the order qty, dated on departure', function () {
        $this->stock->recordIn(20000, now(), null, $this->admin);
        $shipment = Shipment::factory()->create(['departed_at' => '2026-12-09 07:30:00']);

        $movement = $this->stock->recordOutForShipment($shipment, $this->admin);

        expect($movement->type)->toBe(StockMovementType::Out)
            ->and($movement->qty_kg)->toBe($shipment->order->qty_kg)
            ->and($movement->shipment_id)->toBe($shipment->id)
            ->and($movement->moved_at->toDateString())->toBe('2026-12-09')
            ->and($movement->source_note)->toBe("Pengiriman {$shipment->code}");
    });

    it('is idempotent when a shipment is dispatched twice', function () {
        $this->stock->recordIn(20000, now(), null, $this->admin);
        $shipment = Shipment::factory()->create();

        $first = $this->stock->recordOutForShipment($shipment, $this->admin);
        $second = $this->stock->recordOutForShipment($shipment->fresh(), $this->admin);

        expect($second->id)->toBe($first->id)
            ->and(StockMovement::ofType(StockMovementType::Out)->count())->toBe(1)
            ->and($this->stock->onHand())->toBe(bcsub('20000.00', $shipment->order->qty_kg, 2));
    });

    it('is backed by a unique index on shipment_id', function () {
        $shipment = Shipment::factory()->create();
        StockMovement::factory()->outFor($shipment)->create();

        StockMovement::factory()->outFor($shipment)->create();
    })->throws(QueryException::class);

    it('uses the signed-in user when none is passed', function () {
        $this->stock->recordIn(20000, now(), null, $this->admin);
        $this->actingAs($this->admin);

        expect($this->stock->recordOutForShipment(Shipment::factory()->create())->recorded_by)->toBe($this->admin->id);
    });

    it('refuses a cancelled shipment', function () {
        $this->stock->recordIn(20000, now(), null, $this->admin);

        $this->stock->recordOutForShipment(Shipment::factory()->cancelled()->create(), $this->admin);
    })->throws(DomainRuleException::class, 'sudah dibatalkan');

    it('refuses to take more than is on hand', function () {
        $this->stock->recordIn(100, now(), null, $this->admin);

        $this->stock->recordOutForShipment(Shipment::factory()->create(), $this->admin);
    })->throws(InsufficientStockException::class);
});

it('flags low stock against a threshold', function () {
    $this->stock->recordIn(5000, now(), null, $this->admin);

    expect($this->stock->isLow(5000))->toBeFalse()
        ->and($this->stock->isLow('5000.01'))->toBeTrue()
        ->and($this->stock->summary())->toBe(['on_hand' => '5000.00', 'allocated' => '0.00', 'available' => '5000.00']);
});
