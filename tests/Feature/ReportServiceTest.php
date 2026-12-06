<?php

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OrderWorkflow;
use App\Services\PaymentService;
use App\Services\ReportService;
use App\Services\ShipmentService;
use App\Services\StockService;
use App\Support\ReportPeriod;
use Illuminate\Support\Carbon;

/** A moment in the app timezone (Asia/Makassar, WITA). */
function wita(string $at): Carbon
{
    return Carbon::parse($at, 'Asia/Makassar');
}

/** Σ of a decimal key over rows, with bcmath. */
function bcsum(array $rows, string $key): string
{
    return array_reduce($rows, fn (string $c, array $r) => $r[$key] === null ? $c : bcadd($c, $r[$key], 2), '0.00');
}

beforeEach(function () {
    $this->travelTo(wita('2026-11-01 08:00'));
    $this->admin = User::factory()->admin()->create();
    app(StockService::class)->recordIn('500000', today(), 'Stok awal', $this->admin);

    $this->reports = app(ReportService::class);
    $this->shipments = app(ShipmentService::class);
    $this->paymentService = app(PaymentService::class);

    $this->bangli = Customer::factory()->create(['name' => 'Pembeli Bangli', 'business_name' => null]);
    $this->tabanan = Customer::factory()->create(['name' => 'Pembeli Tabanan', 'business_name' => null]);
    $this->truck = Vehicle::factory()->capacity('20000')->create(['plate_number' => 'DK 1 AA']);
    $this->pickup = Vehicle::factory()->capacity('20000')->create(['plate_number' => 'DK 2 BB']);

    /**
     * An accepted order, created at $createdAt, scheduled and (optionally)
     * dispatched at $departAt and completed at $deliverAt, all through
     * ShipmentService, so departed_at and the stock-out row are real.
     */
    $this->deliver = function (string $qty, string $createdAt, ?string $departAt = null, ?Customer $customer = null, string $regency = 'Bangli', ?Vehicle $vehicle = null, ?string $deliverAt = null, string $price = '5000.00'): Shipment {
        $this->travelTo(wita($createdAt));
        $order = Order::factory()->disetujui($price)->qty($qty)->create([
            'customer_id' => ($customer ?? $this->bangli)->id,
            'destination_regency' => $regency,
        ]);
        $shipment = $this->shipments->schedule($order, $vehicle ?? Vehicle::factory()->capacity('20000')->create(), Driver::factory()->create(), $departAt ? wita($departAt)->toDateString() : today()->addDay(), $this->admin);

        if ($departAt) {
            $this->travelTo(wita($departAt));
            $shipment = $this->shipments->dispatch($shipment, $this->admin);
        }

        if ($deliverAt) {
            $this->travelTo(wita($deliverAt));
            $shipment = $this->shipments->complete($shipment, $this->admin);
        }

        return $shipment->refresh();
    };

    $this->pay = function (Order $order, string $amount, string $paidAt) {
        $this->travelTo(wita($paidAt.' 10:00'));

        return $this->paymentService->record($order, $amount, today(), 'Bank Contoh', null, $this->admin);
    };
});

describe('ReportPeriod', function () {
    it('defaults to this month, inclusive of both days', function () {
        $this->travelTo(wita('2026-12-17 09:00'));

        $period = ReportPeriod::fromInput();

        expect($period->preset)->toBe('bulan-ini')
            ->and($period->from->toDateString())->toBe('2026-12-01')
            ->and($period->to->toDateString())->toBe('2026-12-31')
            ->and($period->startsAt()->format('Y-m-d H:i:s'))->toBe('2026-12-01 00:00:00')
            ->and($period->endsBefore()->format('Y-m-d H:i:s'))->toBe('2027-01-01 00:00:00')
            ->and($period->from->timezoneName)->toBe('Asia/Makassar')
            ->and($period->days())->toBe(31)
            ->and($period->label())->toBe('1 Des 2026 – 31 Des 2026')
            ->and($period->slug())->toBe('2026-12-01_2026-12-31');
    });

    it('takes last month without overflowing a short month', function () {
        $this->travelTo(wita('2027-03-31 09:00'));

        $period = ReportPeriod::fromInput('bulan-lalu');

        expect($period->from->toDateString())->toBe('2027-02-01')
            ->and($period->to->toDateString())->toBe('2027-02-28')
            ->and($period->query())->toBe(['periode' => 'bulan-lalu']);
    });

    it('takes a custom range, swaps a reversed one, and falls back to this month when invalid', function () {
        $this->travelTo(wita('2026-12-17 09:00'));

        $custom = ReportPeriod::fromInput('kustom', '2026-11-15', '2026-12-05');
        $reversed = ReportPeriod::fromInput('kustom', '2026-12-05', '2026-11-15');

        expect($custom->from->toDateString())->toBe('2026-11-15')
            ->and($custom->to->toDateString())->toBe('2026-12-05')
            ->and($custom->query())->toBe(['periode' => 'kustom', 'dari' => '2026-11-15', 'sampai' => '2026-12-05'])
            ->and($custom->months())->toBe(['2026-11', '2026-12'])
            ->and($reversed->from->toDateString())->toBe('2026-11-15');

        foreach ([['kustom', '2026-02-30', '2026-12-01'], ['kustom', null, '2026-12-01'], ['kustom', 'x', 'y'], ['kustom', '2024-01-01', '2026-12-01'], ['nope', null, null]] as [$preset, $from, $to]) {
            expect(ReportPeriod::fromInput($preset, $from, $to)->preset)->toBe('bulan-ini');
        }
    });
});

describe('distribution', function () {
    it('BB-21 counts only stock-outs in the period, and every total equals the sum of its rows', function () {
        ($this->deliver)('8000', '2026-11-20 08:00', '2026-11-30 10:00');                                     // November: out of period
        ($this->deliver)('7500.50', '2026-11-28 08:00', '2026-12-02 07:00', $this->bangli, 'Bangli', $this->truck, '2026-12-02 15:00');
        ($this->deliver)('4000', '2026-12-01 08:00', '2026-12-10 07:00', $this->tabanan, 'Tabanan', $this->pickup, '2026-12-10 15:00');
        ($this->deliver)('2000.25', '2026-12-03 08:00', '2026-12-15 07:00', $this->tabanan, 'Karangasem', $this->truck);
        ($this->deliver)('9000', '2026-12-05 08:00');                                                          // scheduled, not dispatched: no kg

        $d = $this->reports->distribution(ReportPeriod::between('2026-12-01', '2026-12-31'));

        $ledger = StockMovement::where('type', StockMovementType::Out)->whereDate('moved_at', '>=', '2026-12-01')->get()->reduce(fn ($c, $m) => bcadd($c, $m->qty_kg, 2), '0.00');

        expect($d['totals']['qty_kg'])->toBe('13500.75')
            ->and($d['totals']['qty_kg'])->toBe($ledger)
            ->and($d['totals']['count'])->toBe(3)
            ->and(bcsum($d['rows'], 'qty_kg'))->toBe($d['totals']['qty_kg'])
            ->and(bcsum($d['rows'], 'value'))->toBe($d['totals']['value'])
            ->and($d['totals']['value'])->toBe(bcmul('13500.75', '5000', 2))
            ->and(collect($d['rows'])->pluck('date')->map->toDateString()->all())->toBe(['2026-12-02', '2026-12-10', '2026-12-15']);

        foreach (['by_month', 'by_regency', 'by_customer', 'by_vehicle'] as $breakdown) {
            expect(bcsum($d[$breakdown], 'qty_kg'))->toBe($d['totals']['qty_kg'], $breakdown)
                ->and(array_sum(array_column($d[$breakdown], 'count')))->toBe($d['totals']['count'], $breakdown);
        }

        expect(collect($d['by_regency'])->pluck('qty_kg', 'label')->all())->toBe(['Bangli' => '7500.50', 'Tabanan' => '4000.00', 'Karangasem' => '2000.25'])
            ->and(collect($d['by_customer'])->pluck('qty_kg', 'label')->all())->toBe(['Pembeli Bangli' => '7500.50', 'Pembeli Tabanan' => '6000.25'])
            ->and(collect($d['by_vehicle'])->pluck('qty_kg', 'label')->all())->toBe(['DK 1 AA' => '9500.75', 'DK 2 BB' => '4000.00'])
            ->and($d['by_month'])->toBe([['month' => '2026-12', 'label' => 'Des 2026', 'count' => 3, 'qty_kg' => '13500.75']]);
    });

    it('includes both end days of the period, in WITA', function () {
        ($this->deliver)('1000', '2026-11-20 08:00', '2026-12-01 00:00');   // first instant of the period
        ($this->deliver)('2000', '2026-11-20 08:00', '2026-12-31 23:30');   // last day, late evening (15.30 UTC)
        ($this->deliver)('4000', '2026-11-20 08:00', '2027-01-01 00:10');   // the next day
        ($this->deliver)('8000', '2026-11-20 08:00', '2026-11-30 23:59');   // the day before

        $d = $this->reports->distribution(ReportPeriod::between('2026-12-01', '2026-12-31'));

        expect($d['totals']['qty_kg'])->toBe('3000.00')
            ->and($d['totals']['count'])->toBe(2);
    });

    it('groups by month across months', function () {
        ($this->deliver)('1000.10', '2026-10-20 08:00', '2026-10-31 23:00');
        ($this->deliver)('2000.20', '2026-10-20 08:00', '2026-11-01 06:00');
        ($this->deliver)('3000.30', '2026-10-20 08:00', '2026-11-30 22:00');
        ($this->deliver)('4000.40', '2026-10-20 08:00', '2026-12-01 01:00');

        $d = $this->reports->distribution(ReportPeriod::between('2026-10-15', '2026-12-31'));

        expect($d['by_month'])->toBe([
            ['month' => '2026-10', 'label' => 'Okt 2026', 'count' => 1, 'qty_kg' => '1000.10'],
            ['month' => '2026-11', 'label' => 'Nov 2026', 'count' => 2, 'qty_kg' => '5000.50'],
            ['month' => '2026-12', 'label' => 'Des 2026', 'count' => 1, 'qty_kg' => '4000.40'],
        ])->and($d['totals']['qty_kg'])->toBe('10001.00');
    });

    it('sums decimals exactly (no float drift)', function () {
        foreach (['0.10', '0.20', '1234.56', '0.44', '19999.99'] as $i => $qty) {
            ($this->deliver)($qty, '2026-11-20 08:00', '2026-12-0'.($i + 1).' 08:00');
        }

        expect($this->reports->distribution(ReportPeriod::between('2026-12-01', '2026-12-31'))['totals']['qty_kg'])->toBe('21235.29');
    });

    it('never counts a cancelled shipment', function () {
        $cancelled = ($this->deliver)('5000', '2026-12-01 08:00');
        app(OrderWorkflow::class)->cancelByAdmin($cancelled->order, $this->admin, 'Batal');

        $rescheduled = ($this->deliver)('3000', '2026-12-02 08:00');
        $this->travelTo(wita('2026-12-03 08:00'));
        $new = $this->shipments->reschedule($rescheduled, $this->pickup, Driver::factory()->create(), '2026-12-04', $this->admin);
        $this->travelTo(wita('2026-12-04 07:00'));
        $this->shipments->dispatch($new, $this->admin);

        $period = ReportPeriod::between('2026-12-01', '2026-12-31');
        $d = $this->reports->distribution($period);
        $deliveries = $this->reports->deliveries($period);

        expect(Shipment::whereNotNull('cancelled_at')->count())->toBe(2)
            ->and($d['totals']['qty_kg'])->toBe('3000.00')
            ->and($d['rows'][0]['vehicle'])->toBe('DK 2 BB')
            ->and($deliveries['totals']['count'])->toBe(1)
            ->and(collect($deliveries['rows'])->pluck('code')->all())->toBe([$new->code]);
    });
});

describe('deliveries', function () {
    it('counts each status, and its departed rows match the distribution rows', function () {
        ($this->deliver)('1000', '2026-11-20 08:00', '2026-12-02 07:00');                          // on the road
        ($this->deliver)('2000', '2026-11-20 08:00', '2026-12-03 07:00', deliverAt: '2026-12-03 15:00'); // done
        ($this->deliver)('3000', '2026-11-20 08:00', '2026-11-29 07:00', deliverAt: '2026-12-01 09:00'); // left in November
        $this->travelTo(wita('2026-12-10 08:00'));
        $order = Order::factory()->disetujui()->qty('4000')->create();
        $this->shipments->schedule($order, $this->pickup, Driver::factory()->create(), '2026-12-20', $this->admin); // planned in December
        $order = Order::factory()->disetujui()->qty('4000')->create();
        $this->shipments->schedule($order, $this->truck, Driver::factory()->create(), '2027-01-02', $this->admin);  // planned in January

        $period = ReportPeriod::between('2026-12-01', '2026-12-31');
        $r = $this->reports->deliveries($period);

        expect(collect($r['by_status'])->mapWithKeys(fn ($row) => [$row['status']->value => $row['count']])->all())
            ->toBe(['dijadwalkan' => 1, 'dalam_pengiriman' => 1, 'selesai' => 1])
            ->and(array_sum(array_column($r['by_status'], 'count')))->toBe($r['totals']['count'])
            ->and($r['totals']['count'])->toBe(count($r['rows']))
            ->and(collect($r['rows'])->whereIn('status', [ShipmentStatus::DalamPengiriman, ShipmentStatus::Selesai])->count())
            ->toBe($this->reports->distribution($period)['totals']['count']);
    });
});

describe('orders', function () {
    it('summarises orders submitted in the period by status; totals equal the rows', function () {
        $this->travelTo(wita('2026-11-30 23:59'));
        Order::factory()->qty('999')->create();                       // November
        $this->travelTo(wita('2026-12-01 00:00'));
        Order::factory()->qty('1000')->create();                      // Menunggu penawaran
        Order::factory()->disetujui('5000')->qty('2000.50')->create();
        Order::factory()->selesai('4000')->qty('3000')->create();
        $this->travelTo(wita('2026-12-31 23:59'));
        $cancelled = Order::factory()->dijadwalkan('6000')->qty('4000')->create();
        Order::factory()->dibatalkan()->qty('500')->create();
        $this->travelTo(wita('2027-01-01 00:00'));
        Order::factory()->qty('777')->create();                       // January

        // An order cancelled after acceptance keeps its total_amount but has no live deal.
        $cancelled->forceFill(['status' => OrderStatus::Dibatalkan])->save();

        $o = $this->reports->orders(ReportPeriod::between('2026-12-01', '2026-12-31'));
        $byStatus = collect($o['by_status'])->keyBy(fn ($row) => $row['status']->value);

        expect($o['totals']['count'])->toBe(5)
            ->and($o['totals']['qty_kg'])->toBe('10500.50')
            ->and($o['totals']['value'])->toBe(bcadd(bcmul('2000.50', '5000', 2), bcmul('3000', '4000', 2), 2))
            ->and(bcsum($o['rows'], 'qty_kg'))->toBe($o['totals']['qty_kg'])
            ->and(bcsum($o['rows'], 'value'))->toBe($o['totals']['value'])
            ->and(bcsum($o['by_status'], 'qty_kg'))->toBe($o['totals']['qty_kg'])
            ->and(bcsum($o['by_status'], 'value'))->toBe($o['totals']['value'])
            ->and(array_sum(array_column($o['by_status'], 'count')))->toBe(5)
            ->and(count($o['by_status']))->toBe(count(OrderStatus::cases()))
            ->and($byStatus['dibatalkan']['count'])->toBe(2)
            ->and($byStatus['dibatalkan']['value'])->toBeNull()
            ->and($byStatus['menunggu_penawaran']['value'])->toBeNull()
            ->and($byStatus['ditawarkan']['count'])->toBe(0);
    });
});

describe('payments', function () {
    it('BB-21 sums cash received by paid_at, both end days included', function () {
        $a = ($this->deliver)('1000', '2026-11-20 08:00', '2026-11-25 08:00')->order;   // Rp 5.000.000
        $b = ($this->deliver)('2000', '2026-11-20 08:00', '2026-11-25 09:00', $this->tabanan)->order; // Rp 10.000.000

        ($this->pay)($a, '1000000', '2026-11-30');
        ($this->pay)($a, '1500000.50', '2026-12-01');
        ($this->pay)($b, '2500000', '2026-12-31');
        ($this->pay)($b, '700000', '2027-01-01');

        $p = $this->reports->payments(ReportPeriod::between('2026-12-01', '2026-12-31'));

        expect($p['totals']['amount'])->toBe('4000000.50')
            ->and($p['totals']['count'])->toBe(2)
            ->and(bcsum($p['rows'], 'amount'))->toBe($p['totals']['amount'])
            ->and(bcsum($p['by_customer'], 'amount'))->toBe($p['totals']['amount'])
            ->and(collect($p['rows'])->pluck('date')->map->toDateString()->all())->toBe(['2026-12-01', '2026-12-31']);
    });

    it('lists receivables from PaymentService, and an order cancelled after acceptance is never one', function () {
        $owing = ($this->deliver)('1000', '2026-11-20 08:00', '2026-11-25 08:00')->order;          // Rp 5.000.000
        $paid = ($this->deliver)('1000', '2026-11-20 08:00', '2026-11-25 09:00', $this->tabanan)->order;
        $cancelled = ($this->deliver)('2000', '2026-11-26 08:00')->order;                          // scheduled, then cancelled

        ($this->pay)($owing, '1250000', '2026-12-01');
        ($this->pay)($paid, '5000000', '2026-12-01');
        ($this->pay)($cancelled, '3000000', '2026-12-02');                                         // a down payment
        app(OrderWorkflow::class)->cancelByAdmin($cancelled->refresh(), $this->admin, 'Batal');

        $p = $this->reports->payments(ReportPeriod::between('2026-12-01', '2026-12-31'));

        expect(collect($p['receivables'])->pluck('code')->all())->toBe([$owing->code])
            ->and($p['receivables'][0]['balance'])->toBe('3750000.00')
            ->and($p['receivables'][0]['paid'])->toBe('1250000.00')
            ->and($p['outstanding'])->toBe('3750000.00')
            ->and($p['outstanding'])->toBe(bcsum($p['receivables'], 'balance'))
            ->and($p['outstanding'])->toBe($this->paymentService->outstandingTotal())
            // Cash received still includes the down payment on the cancelled order.
            ->and($p['totals']['amount'])->toBe('9250000.00');
    });
});

describe('report()', function () {
    it('returns every section for one period', function () {
        $this->travelTo(wita('2026-12-17 09:00'));
        $report = $this->reports->report(ReportPeriod::fromInput());

        expect(array_keys($report))->toBe(['period', 'generated_at', 'orders', 'distribution', 'deliveries', 'payments'])
            ->and($report['period']->slug())->toBe('2026-12-01_2026-12-31')
            ->and($report['distribution']['totals'])->toBe(['count' => 0, 'qty_kg' => '0.00', 'value' => '0.00'])
            ->and($report['distribution']['by_month'][0]['qty_kg'])->toBe('0.00');
    });
});

describe('dashboards', function () {
    it('monthlyDistribution gives the last 6 months with zeros, matching the report', function () {
        ($this->deliver)('1000', '2026-06-20 08:00', '2026-06-30 23:00');   // 7 months back: left out
        ($this->deliver)('2000.50', '2026-07-01 08:00', '2026-07-02 08:00');
        ($this->deliver)('3000', '2026-07-01 08:00', '2026-09-15 08:00');
        ($this->deliver)('4000', '2026-07-01 08:00', '2026-12-31 23:30');
        $this->travelTo(wita('2026-12-31 23:45'));

        $monthly = $this->reports->monthlyDistribution(6);

        expect($monthly)->toBe([
            ['month' => '2026-07', 'label' => 'Jul 2026', 'qty_kg' => '2000.50'],
            ['month' => '2026-08', 'label' => 'Agt 2026', 'qty_kg' => '0.00'],
            ['month' => '2026-09', 'label' => 'Sep 2026', 'qty_kg' => '3000.00'],
            ['month' => '2026-10', 'label' => 'Okt 2026', 'qty_kg' => '0.00'],
            ['month' => '2026-11', 'label' => 'Nov 2026', 'qty_kg' => '0.00'],
            ['month' => '2026-12', 'label' => 'Des 2026', 'qty_kg' => '4000.00'],
        ]);

        $report = $this->reports->distribution(ReportPeriod::between('2026-07-01', '2026-12-31'));
        expect(collect($report['by_month'])->pluck('qty_kg', 'month')->all())
            ->toBe(collect($monthly)->pluck('qty_kg', 'month')->all());
    });

    it('counts what needs action; deliveries today and this week ignore cancelled and finished ones', function () {
        $this->travelTo(wita('2026-12-16 08:00')); // a Wednesday
        Order::factory()->count(2)->create();                       // menunggu penawaran
        Order::factory()->ditolakPembeli()->create();               // can be offered again
        Order::factory()->ditawarkan()->create();
        Order::factory()->disetujui()->qty('1000')->create();

        $today = ($this->deliver)('1000', '2026-12-16 08:00');      // scheduled for tomorrow by default
        $this->shipments->reschedule($today, Vehicle::factory()->create(), Driver::factory()->create(), '2026-12-16', $this->admin);
        $cancelled = ($this->deliver)('1000', '2026-12-16 08:00');
        $cancelled = $this->shipments->reschedule($cancelled, Vehicle::factory()->create(), Driver::factory()->create(), '2026-12-16', $this->admin);
        app(OrderWorkflow::class)->cancelByAdmin($cancelled->order, $this->admin, 'Batal');
        ($this->deliver)('1000', '2026-12-16 08:00', '2026-12-16 09:00', deliverAt: '2026-12-16 12:00'); // done today
        ($this->deliver)('1000', '2026-12-16 08:00');               // tomorrow (Thursday): this week
        $this->travelTo(wita('2026-12-16 13:00'));

        $d = $this->reports->adminDashboard();

        expect($d['awaiting_offer'])->toBe(3)
            ->and($d['awaiting_reply'])->toBe(1)
            ->and($d['to_schedule'])->toBe(1)
            ->and($d['deliveries_today'])->toBe(1)
            ->and($d['deliveries_week'])->toBe(2)
            ->and($d['week'])->toBe(['2026-12-14', '2026-12-20'])
            ->and($d['stock'])->toBe(app(StockService::class)->summary())
            ->and($d['outstanding'])->toBe($this->paymentService->outstandingTotal())
            ->and($d['monthly'])->toHaveCount(6)
            ->and($d['latest_orders'])->toHaveCount(6);
    });

    it('buyerDashboard shows only that customer\'s data', function () {
        $mine = ($this->deliver)('1000', '2026-12-01 08:00', '2026-12-02 08:00', $this->bangli)->order;
        $theirs = ($this->deliver)('2000', '2026-12-01 08:00', '2026-12-02 09:00', $this->tabanan)->order;
        PriceOffer::factory()->for(Order::factory()->ditawarkan()->state(['customer_id' => $this->bangli->id]))->create();
        PriceOffer::factory()->for(Order::factory()->ditawarkan()->state(['customer_id' => $this->tabanan->id]))->create();

        $d = $this->reports->buyerDashboard($this->bangli);

        expect($d['deliveries']->pluck('order_id')->all())->toBe([$mine->id])
            ->and($d['offers'])->toHaveCount(1)
            ->and($d['offers']->pluck('customer_id')->all())->toBe([$this->bangli->id])
            ->and($d['receivables']->pluck('id')->all())->toBe([$mine->id])
            ->and($d['outstanding'])->toBe($this->paymentService->outstandingTotal($this->bangli))
            ->and($d['outstanding'])->not->toBe($this->paymentService->outstandingTotal())
            ->and($theirs->customer_id)->toBe($this->tabanan->id);

        $none = $this->reports->buyerDashboard(null);
        expect($none['offers'])->toBeEmpty()
            ->and($none['deliveries'])->toBeEmpty()
            ->and($none['receivables'])->toBeEmpty()
            ->and($none['outstanding'])->toBe('0.00');
    });
});
