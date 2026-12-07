<?php

use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PaymentService;
use App\Services\ShipmentService;
use App\Services\StockService;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * One fixed fixture in December 2026 (WITA): two deliveries (one done, one
 * on the road), one planned, one order waiting for an offer, and two
 * payments. Returns the figures the report must show.
 */
function reportPageFixture(User $admin): void
{
    $at = fn (string $time) => test()->travelTo(Carbon::parse($time, 'Asia/Makassar'));
    $shipments = app(ShipmentService::class);

    $at('2026-12-01 08:00');
    app(StockService::class)->recordIn('100000', today(), 'Stok awal', $admin);
    $a = Customer::factory()->create(['name' => 'Toko Contoh A', 'business_name' => null]);
    $b = Customer::factory()->create(['name' => 'Peternakan Contoh B', 'business_name' => null]);

    $orderA = Order::factory()->for($a)->disetujui('5200')->qty('7500.50')->create(['destination_regency' => 'Bangli']);
    $orderB = Order::factory()->for($b)->disetujui('5000')->qty('4000')->create(['destination_regency' => 'Tabanan']);
    Order::factory()->for($b)->qty('3000')->create(['destination_regency' => 'Tabanan']);

    $sa = $shipments->schedule($orderA, Vehicle::factory()->capacity('10000')->create(['plate_number' => 'DK 1001 AA']), Driver::factory()->create(), '2026-12-03', $admin);
    $sb = $shipments->schedule($orderB, Vehicle::factory()->capacity('10000')->create(['plate_number' => 'DK 2002 BB']), Driver::factory()->create(), '2026-12-04', $admin);

    $at('2026-12-03 07:00');
    $shipments->dispatch($sa, $admin);
    $at('2026-12-03 15:00');
    $shipments->complete($sa, $admin);
    $at('2026-12-04 07:00');
    $shipments->dispatch($sb, $admin);

    $at('2026-12-05 10:00');
    app(PaymentService::class)->record($orderA, '10000000', today(), 'Bank Contoh', 'TRF-001', $admin);
    $at('2026-12-06 10:00');
    app(PaymentService::class)->record($orderB, '20000000', today(), 'Bank Contoh', 'TRF-002', $admin);

    $at('2026-12-17 09:00');
}

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

describe('access', function () {
    it('redirects a guest to login', function (string $route) {
        $this->get(route($route))->assertRedirect(route('login'));
    })->with(['admin.reports.index', 'admin.reports.pdf', 'admin.reports.excel']);

    it('refuses a buyer', function (string $route) {
        $this->actingAs(Customer::factory()->withUser()->create()->user)->get(route($route))->assertForbidden();
    })->with(['admin.reports.index', 'admin.reports.pdf', 'admin.reports.excel']);

    it('shows the report to an admin, with the sidebar item', function () {
        $this->actingAs($this->admin)->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Laporan')
            ->assertSee(route('admin.reports.index'), false);
    });
});

describe('page', function () {
    beforeEach(fn () => reportPageFixture($this->admin));

    it('defaults to this month and the Pesanan tab', function () {
        $this->actingAs($this->admin)->get(route('admin.reports.index'))
            ->assertOk()
            ->assertViewHas('tab', 'pesanan')
            ->assertViewHas('report', fn (array $r) => $r['period']->slug() === '2026-12-01_2026-12-31')
            ->assertSee('1 Des 2026 – 31 Des 2026')
            ->assertSee('Per status')
            ->assertSee('Rincian pesanan')
            ->assertSee('14.500,5', false); // 7.500,5 + 4.000 + 3.000 kg ordered
    });

    it('shows each tab with the service figures', function (string $tab, array $see) {
        $this->actingAs($this->admin)->get(route('admin.reports.index', ['tab' => $tab]))
            ->assertOk()
            ->assertViewHas('tab', $tab)
            ->assertSeeInOrder($see);
    })->with([
        'distribusi' => ['distribusi', ['Jagung terkirim', '11.500,5', 'Status pengiriman', 'Per bulan', 'Des 2026', 'Per kabupaten tujuan', 'Bangli', 'Per kendaraan', 'DK 1001 AA', 'Rincian distribusi']],
        'pembayaran' => ['pembayaran', ['Uang diterima', 'Rp 30.000.000', 'Sisa tagihan saat ini', 'Per pelanggan', 'Rincian pembayaran', 'TRF-001', 'Sisa tagihan per pesanan']],
    ]);

    it('BB-21 filters a custom period: only data in it', function () {
        $this->actingAs($this->admin)->get(route('admin.reports.index', ['periode' => 'kustom', 'dari' => '2026-12-04', 'sampai' => '2026-12-04', 'tab' => 'distribusi']))
            ->assertOk()
            ->assertViewHas('filterInvalid', false)
            ->assertViewHas('report', fn (array $r) => $r['distribution']['totals']['qty_kg'] === '4000.00' && $r['distribution']['totals']['count'] === 1)
            ->assertSee('4 Des 2026')
            ->assertDontSee('DK 1001 AA');
    });

    it('shows last month as empty states, not errors', function () {
        $this->actingAs($this->admin)->get(route('admin.reports.index', ['periode' => 'bulan-lalu', 'tab' => 'distribusi']))
            ->assertOk()
            ->assertSee('1 Nov 2026 – 30 Nov 2026')
            ->assertSee('Belum ada jagung yang dikirim dalam periode ini');
    });

    it('falls back to this month with a notice for an invalid period', function (array $query) {
        $this->actingAs($this->admin)->get(route('admin.reports.index', $query))
            ->assertOk()
            ->assertViewHas('filterInvalid', true)
            ->assertViewHas('report', fn (array $r) => $r['period']->preset === 'bulan-ini')
            ->assertSee('Periode tidak valid');
    })->with([
        'bad date' => [['periode' => 'kustom', 'dari' => '2026-13-01', 'sampai' => '2026-12-31']],
        'too long' => [['periode' => 'kustom', 'dari' => '2024-01-01', 'sampai' => '2026-12-31']],
        'unknown preset' => [['periode' => 'tahun-ini']],
        'array' => [['periode' => ['kustom']]],
    ]);

    it('links the exports with the same period', function () {
        $query = ['periode' => 'kustom', 'dari' => '2026-12-02', 'sampai' => '2026-12-09'];

        $this->actingAs($this->admin)->get(route('admin.reports.index', $query))
            ->assertSee(e(route('admin.reports.pdf', $query)), false)
            ->assertSee(e(route('admin.reports.excel', $query)), false);
    });
});

describe('PDF', function () {
    beforeEach(fn () => reportPageFixture($this->admin));

    it('A-10 downloads an A4 PDF named after the period', function () {
        $response = $this->actingAs($this->admin)->get(route('admin.reports.pdf', ['periode' => 'kustom', 'dari' => '2026-12-01', 'sampai' => '2026-12-15']));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('laporan-2026-12-01_2026-12-15.pdf');

        expect($response->getContent())->toStartWith('%PDF-')
            ->and($response->getContent())->toMatch('/MediaBox \[0(\.0+)? 0(\.0+)? 595\.2\d* 841\.8\d*\]/');
    });

    it('T6.6 embeds only a subset of the font, so the file stays small', function () {
        $pdf = $this->actingAs($this->admin)->get(route('admin.reports.pdf'))->getContent();

        expect(preg_match('#/BaseFont /[A-Z]{6}\+DejaVuSans#', $pdf))->toBe(1)
            ->and(strlen($pdf))->toBeLessThan(200_000);
    });

    it('BB-22 the PDF renders the same report the screen shows', function () {
        $pdfData = null;
        View::composer('pdf.report', function ($view) use (&$pdfData) {
            $pdfData = $view->getData();
        });

        $screen = $this->actingAs($this->admin)->get(route('admin.reports.index'))->viewData('report');
        $this->actingAs($this->admin)->get(route('admin.reports.pdf'))->assertOk();

        // Only the print times (generated_at, payments.as_of) may differ.
        $strip = function (array $r) {
            unset($r['generated_at'], $r['payments']['as_of']);
            $r['period'] = $r['period']->slug();

            return $r;
        };
        $pdf = $pdfData['report'];

        expect($strip($pdf))->toEqual($strip($screen));

        $html = view('pdf.report', ['report' => $pdf, 'business' => Settings::businessProfile()])->render();
        foreach ([kg($screen['orders']['totals']['qty_kg']), kg($screen['distribution']['totals']['qty_kg']), rupiah($screen['distribution']['totals']['value']), rupiah($screen['payments']['totals']['amount']), rupiah($screen['payments']['outstanding']), 'DK 1001 AA', 'TRF-002', '1 Des 2026 – 31 Des 2026'] as $figure) {
            expect($html)->toContain($figure);
        }
    });
});

/** Download the Excel file for a query and load it. */
function downloadReportXlsx(array $query = []): Spreadsheet
{
    $response = test()->get(route('admin.reports.excel', $query));
    $response->assertOk();

    return IOFactory::load($response->getFile()->getPathname());
}

/** The cell in column $col on the first row whose column A is $label. */
function cellBesideLabel(Worksheet $sheet, string $label, string $col = 'B'): Cell
{
    foreach ($sheet->getRowIterator() as $row) {
        $i = $row->getRowIndex();
        if ($sheet->getCell("A{$i}")->getValue() === $label) {
            return $sheet->getCell("{$col}{$i}");
        }
    }

    throw new RuntimeException("No row labelled [{$label}] in sheet {$sheet->getTitle()}.");
}

describe('Excel', function () {
    beforeEach(fn () => reportPageFixture($this->admin));

    it('A-11 downloads an xlsx named after the period, one sheet per tab', function () {
        $response = $this->actingAs($this->admin)->get(route('admin.reports.excel', ['periode' => 'kustom', 'dari' => '2026-12-01', 'sampai' => '2026-12-15']));

        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload('laporan-2026-12-01_2026-12-15.xlsx');

        $book = IOFactory::load($response->getFile()->getPathname());

        expect($book->getSheetNames())->toBe(['Pesanan', 'Distribusi', 'Pembayaran'])
            ->and($book->getSheet(0)->getCell('B2')->getValue())->toBe('1 Des 2026 – 15 Des 2026 (15 hari, WITA)');
    });

    it('writes numbers as numeric cells with number formats, dates as dates, and codes as text', function () {
        $this->actingAs($this->admin);
        $book = downloadReportXlsx();
        $dist = $book->getSheetByName('Distribusi');

        $kg = cellBesideLabel($dist, 'Jagung terkirim (kg)');
        expect($kg->getDataType())->toBe(DataType::TYPE_NUMERIC)
            ->and($kg->getValue())->toEqual(11500.5)
            ->and($kg->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.00')
            ->and(cellBesideLabel($dist, 'Pengiriman berangkat')->getValue())->toBe(2);

        // PhpSpreadsheet recycles Cell objects, so keep coordinates and re-read each cell.
        $pay = $book->getSheetByName('Pembayaran');
        $line = null;
        foreach ($pay->getRowIterator() as $row) {
            if ($pay->getCell('B'.$row->getRowIndex())->getValue() === 'ORD-'.now()->format('ym').'-0001') {
                $line = $row->getRowIndex();
                break;
            }
        }

        expect($line)->not->toBeNull()
            ->and($pay->getCell("A{$line}")->getDataType())->toBe(DataType::TYPE_NUMERIC)
            ->and($pay->getCell("A{$line}")->getStyle()->getNumberFormat()->getFormatCode())->toBe('dd/mm/yyyy')
            ->and($pay->getCell("A{$line}")->getFormattedValue())->toBe('05/12/2026')
            ->and($pay->getCell("E{$line}")->getDataType())->toBe(DataType::TYPE_STRING)
            ->and($pay->getCell("E{$line}")->getValue())->toBe('TRF-001')
            ->and($pay->getCell("F{$line}")->getValue())->toEqual(10000000)
            ->and($pay->getCell("F{$line}")->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0.00');
    });

    it('BB-22 the Excel numbers match the screen', function () {
        $this->actingAs($this->admin);
        $screen = $this->get(route('admin.reports.index'))->viewData('report');
        $book = downloadReportXlsx();

        $expect = fn (string $sheet, string $label, string $figure) => expect((string) cellBesideLabel($book->getSheetByName($sheet), $label)->getValue())
            ->toBe(rtrim(rtrim($figure, '0'), '.'), "{$sheet} / {$label}");

        $expect('Pesanan', 'Pesanan masuk', (string) $screen['orders']['totals']['count']);
        $expect('Pesanan', 'Jumlah dipesan (kg)', $screen['orders']['totals']['qty_kg']);
        $expect('Pesanan', 'Nilai kesepakatan (Rp)', $screen['orders']['totals']['value']);
        $expect('Distribusi', 'Jagung terkirim (kg)', $screen['distribution']['totals']['qty_kg']);
        $expect('Distribusi', 'Pengiriman berangkat', (string) $screen['distribution']['totals']['count']);
        $expect('Distribusi', 'Nilai penjualan (Rp)', $screen['distribution']['totals']['value']);
        $expect('Pembayaran', 'Uang diterima (Rp)', $screen['payments']['totals']['amount']);
        $expect('Pembayaran', 'Sisa tagihan saat ini (Rp)', $screen['payments']['outstanding']);

        // Each status row of the Pesanan sheet equals the screen's row.
        foreach ($screen['orders']['by_status'] as $row) {
            expect(cellBesideLabel($book->getSheetByName('Pesanan'), $row['status']->label())->getValue())->toBe($row['count']);
        }

        // The Per kendaraan rows of the Distribusi sheet.
        foreach ($screen['distribution']['by_vehicle'] as $row) {
            expect((string) cellBesideLabel($book->getSheetByName('Distribusi'), $row['label'], 'C')->getValue())->toBe(rtrim(rtrim($row['qty_kg'], '0'), '.'));
        }
    });
});
