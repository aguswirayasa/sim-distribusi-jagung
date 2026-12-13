<?php

use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\OrderWorkflow;
use App\Services\ShipmentService;
use App\Services\StockService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-16 09:00', 'Asia/Makassar')); // a Wednesday
    $this->admin = User::factory()->admin()->create();
});

it('redirects a guest, refuses a buyer and shows the dashboard to an admin', function () {
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    $this->actingAs(Customer::factory()->withUser()->create()->user)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Dasbor');
});

it('A-01 shows empty states, not an empty chart, when there is no data', function () {
    $this->actingAs($this->admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Stok tersedia')
        ->assertSee('Belum ada stok. Catat stok masuk dari petani.')
        ->assertSee('Belum ada jagung yang dikirim dalam 6 bulan terakhir')
        ->assertSee('Belum ada pesanan')
        ->assertSee('Rp 0')
        ->assertDontSee('data-chart', false)
        ->assertDontSee('<canvas', false);
});

describe('with data', function () {
    beforeEach(function () {
        $stock = app(StockService::class);
        $shipments = app(ShipmentService::class);
        $stock->recordIn('60000', '2026-09-01', 'Stok awal', $this->admin);

        $this->waiting = Order::factory()->qty('3000')->create();
        $this->rejected = Order::factory()->ditolakPembeli()->create();
        $this->offered = Order::factory()->ditawarkan()->create();
        $this->approved = Order::factory()->disetujui()->qty('5000')->create();

        // Departed in October: one bar in the chart.
        $this->travelTo(Carbon::parse('2026-10-05 07:00', 'Asia/Makassar'));
        $done = Order::factory()->disetujui()->qty('7500')->create();
        $s = $shipments->schedule($done, Vehicle::factory()->capacity('10000')->create(), Driver::factory()->create(), today(), $this->admin);
        $shipments->dispatch($s, $this->admin);

        // Today: one active delivery and one whose order was cancelled.
        $this->travelTo(Carbon::parse('2026-12-16 08:00', 'Asia/Makassar'));
        $this->today = Order::factory()->disetujui()->qty('2000')->create();
        $shipments->schedule($this->today, Vehicle::factory()->create(), Driver::factory()->create(), today(), $this->admin);
        $this->cancelled = Order::factory()->disetujui()->qty('1000')->create();
        $shipments->schedule($this->cancelled, Vehicle::factory()->create(), Driver::factory()->create(), today(), $this->admin);
        app(OrderWorkflow::class)->cancelByAdmin($this->cancelled, $this->admin, 'Batal');

        $this->travelTo(Carbon::parse('2026-12-16 09:00', 'Asia/Makassar'));
    });

    it('A-01 shows available stock, what needs action and the receivables', function () {
        $stock = app(StockService::class)->summary();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('awaiting_offer', 2)
            ->assertViewHas('awaiting_reply', 1)
            ->assertViewHas('to_schedule', 1)
            ->assertViewHas('deliveries_today', 1)
            ->assertSee(format_id_number($stock['available']))
            ->assertSee(kg($stock['on_hand']))
            ->assertSee(kg($stock['allocated']))
            ->assertSeeInOrder(['Stok tersedia', 'Perlu tindakan', 'Total sisa tagihan', 'Jagung terkirim per bulan', 'Pesanan terbaru']);
    });

    it('links each count to the filtered list that already exists', function () {
        $html = $this->actingAs($this->admin)->get(route('admin.dashboard'))->getContent();

        $links = [
            route('admin.orders.index', ['status' => 'perlu-penawaran']) => [$this->waiting->code, $this->rejected->code],
            route('admin.orders.index', ['status' => 'ditawarkan']) => [$this->offered->code],
            route('admin.orders.index', ['status' => 'disetujui']) => [$this->approved->code],
            route('admin.shipments.index', ['dari' => '2026-12-16', 'sampai' => '2026-12-16']) => [$this->today->code],
            route('admin.shipments.index', ['dari' => '2026-12-14', 'sampai' => '2026-12-20']) => [$this->today->code],
            route('admin.payments.index') => [$this->approved->code],
        ];

        foreach ($links as $url => $codes) {
            expect($html)->toContain('href="'.e($url).'"');
            $this->get($url)->assertOk()->assertSee($codes);
        }

        // The filtered lists leave out what the count leaves out.
        $this->get(route('admin.shipments.index', ['dari' => '2026-12-16', 'sampai' => '2026-12-16']))->assertDontSee($this->cancelled->code);
        $this->get(route('admin.orders.index', ['status' => 'perlu-penawaran']))->assertDontSee($this->offered->code);
    });

    it('draws a bar chart of the last 6 months from ReportService', function () {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-chart="bar"', false)
            ->assertSee('data-labels=\'["Jul 2026","Agt 2026","Sep 2026","Okt 2026","Nov 2026","Des 2026"]\'', false)
            ->assertSee('data-values=\'[0,0,0,7500,0,0]\'', false)
            ->assertSee('6 bulan terakhir · 7.500 kg')
            ->assertDontSee('Belum ada jagung yang dikirim dalam 6 bulan terakhir');
    });

    it('lists the latest orders; a cancelled order gets no payment chip', function () {
        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();

        $response->assertSee($this->cancelled->code)
            ->assertSee(route('admin.orders.show', $this->cancelled), false);

        $row = str($response->getContent())->after($this->cancelled->code)->before('</tr>');
        expect((string) $row)->toContain('Dibatalkan')->not->toContain('Belum bayar');
    });

    it('has one primary button', function () {
        expect(substr_count($this->actingAs($this->admin)->get(route('admin.dashboard'))->getContent(), 'btn-primary'))->toBe(1);
    });
});
