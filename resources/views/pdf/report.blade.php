{{--
    A-10 Laporan as an A4 PDF (dompdf). Renders the same $report array as the
    report page and the Excel file (BB-22): every tab, one after the other.
    Like the surat jalan, it uses DejaVu Sans (bundled with dompdf) and the
    token colours as hex: primary #2F6B3D, accent #ABF600, ink #111111,
    ink-muted #55615A, line #DCE2DA, surface-muted #F1F4EE, warning #8A6210.
    Keep them in sync with resources/css/app.css.
--}}
@php
    $period = $report['period'];
    $orders = $report['orders'];
    $dist = $report['distribution'];
    $deliveries = $report['deliveries'];
    $pay = $report['payments'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan {{ $period->label() }}</title>
    <style>
        @page { margin: 16mm 14mm 18mm; }
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #111111; line-height: 1.35; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .muted { color: #55615A; }
        .small { font-size: 7.5pt; }
        .bold { font-weight: bold; }
        .right { text-align: right; }
        .nowrap { white-space: nowrap; }

        .brand td { vertical-align: middle; }
        .mark { width: 34px; height: 34px; background: #2F6B3D; border-radius: 7px; position: relative; }
        .bar { position: absolute; bottom: 8px; width: 5px; background: #ABF600; border-radius: 2px; }
        .brand-name { font-size: 12pt; font-weight: bold; }

        .title { margin-top: 10px; padding: 9px 0; border-top: 2px solid #2F6B3D; border-bottom: 1px solid #DCE2DA; }
        .title h1 { margin: 0; font-size: 16pt; }
        .period { font-size: 11pt; font-weight: bold; }

        h2 { font-size: 12pt; margin: 18px 0 6px; padding-bottom: 4px; border-bottom: 1px solid #2F6B3D; }
        h3 { font-size: 9.5pt; margin: 12px 0 4px; }

        .stats td { width: 33.33%; padding: 0 4px; }
        .stats td:first-child { padding-left: 0; }
        .stats td:last-child { padding-right: 0; }
        .stat { border: 1px solid #DCE2DA; border-radius: 6px; padding: 7px 9px; }
        .stat .label { font-size: 7.5pt; font-weight: bold; color: #55615A; }
        .stat .value { font-size: 12pt; font-weight: bold; margin-top: 2px; }

        .data th { background: #F1F4EE; font-size: 7.5pt; text-align: left; padding: 5px 6px; border-bottom: 1px solid #DCE2DA; }
        .data th.right { text-align: right; }
        .data td { padding: 4px 6px; border-bottom: 1px solid #DCE2DA; }
        .data tr.total td { font-weight: bold; border-top: 1px solid #111111; border-bottom: none; }
        .data tr { page-break-inside: avoid; }

        .split td.half { width: 50%; padding: 0 6px; }
        .split td.half:first-child { padding-left: 0; }
        .split td.half:last-child { padding-right: 0; }

        .empty { color: #55615A; padding: 6px 0; }
        .note { font-size: 7.5pt; color: #55615A; margin-top: 4px; }
        .keep { page-break-inside: avoid; }

        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #55615A; border-top: 1px solid #DCE2DA; padding-top: 3px; }
    </style>
</head>
<body>
    <div class="footer">
        Laporan {{ $business['name'] ?: 'UD Prasetya' }} · {{ $period->label() }} · dicetak {{ waktu($report['generated_at']) }}
    </div>

    <table class="brand">
        <tr>
            <td style="width: 44px;">
                <div class="mark">
                    <div class="bar" style="left: 7px; height: 10px;"></div>
                    <div class="bar" style="left: 14.5px; height: 18px;"></div>
                    <div class="bar" style="left: 22px; height: 13px;"></div>
                </div>
            </td>
            <td>
                <div class="brand-name">{{ $business['name'] ?: 'UD Prasetya' }}</div>
                <div class="muted">Distribusi jagung</div>
            </td>
            <td class="right small muted">
                {{ $business['address'] }}
                @if ($business['phone'])<br>Telp. {{ $business['phone'] }}@endif
                @if ($business['email'])<br>{{ $business['email'] }}@endif
            </td>
        </tr>
    </table>

    <div class="title">
        <table>
            <tr>
                <td><h1>Laporan distribusi</h1></td>
                <td class="right">
                    <div class="period">{{ $period->label() }}</div>
                    <div class="muted small">{{ $period->days() }} hari, WITA · dicetak {{ waktu($report['generated_at']) }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="stats" style="margin-top: 10px;">
        <tr>
            <td><div class="stat"><div class="label">Pesanan masuk</div><div class="value">{{ $orders['totals']['count'] }}</div><div class="muted small">{{ kg($orders['totals']['qty_kg']) }}</div></div></td>
            <td><div class="stat"><div class="label">Jagung terkirim</div><div class="value">{{ kg($dist['totals']['qty_kg']) }}</div><div class="muted small">{{ ton($dist['totals']['qty_kg']) }} · {{ $dist['totals']['count'] }} pengiriman</div></div></td>
            <td><div class="stat"><div class="label">Uang diterima</div><div class="value">{{ rupiah($pay['totals']['amount']) }}</div><div class="muted small">{{ $pay['totals']['count'] }} transaksi</div></div></td>
        </tr>
    </table>

    {{-- Pesanan --}}
    <h2>Pesanan</h2>
    <p class="note" style="margin-top: 0;">Pesanan yang dibuat dalam periode ini. Nilai hanya dari pesanan yang disetujui dan tidak dibatalkan.</p>
    <table class="data">
        <thead><tr><th>Status</th><th class="right">Pesanan</th><th class="right">Jumlah</th><th class="right">Nilai</th></tr></thead>
        <tbody>
            @foreach ($orders['by_status'] as $row)
                <tr>
                    <td>{{ $row['status']->label() }}</td>
                    <td class="right">{{ $row['count'] }}</td>
                    <td class="right nowrap">{{ kg($row['qty_kg']) }}</td>
                    <td class="right nowrap">{{ $row['value'] === null ? '—' : rupiah($row['value']) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td>Total</td>
                <td class="right">{{ $orders['totals']['count'] }}</td>
                <td class="right nowrap">{{ kg($orders['totals']['qty_kg']) }}</td>
                <td class="right nowrap">{{ rupiah($orders['totals']['value']) }}</td>
            </tr>
        </tbody>
    </table>

    <h3>Rincian pesanan</h3>
    @if ($orders['rows'] === [])
        <p class="empty">Tidak ada pesanan dalam periode ini.</p>
    @else
        <table class="data">
            <thead><tr><th>Tanggal</th><th>Pesanan</th><th>Pelanggan</th><th>Tujuan</th><th class="right">Jumlah</th><th>Status</th><th class="right">Nilai</th></tr></thead>
            <tbody>
                @foreach ($orders['rows'] as $row)
                    <tr>
                        <td class="nowrap">{{ tanggal($row['date']) }}</td>
                        <td class="nowrap bold">{{ $row['code'] }}</td>
                        <td>{{ $row['customer'] }}</td>
                        <td>{{ $row['regency'] }}</td>
                        <td class="right nowrap">{{ kg($row['qty_kg']) }}</td>
                        <td>{{ $row['status']->label() }}</td>
                        <td class="right nowrap">{{ $row['value'] === null ? '—' : rupiah($row['value']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Distribusi --}}
    <div class="keep">
    <h2>Distribusi</h2>
    <p class="note" style="margin-top: 0;">Jagung yang keluar gudang, menurut tanggal berangkat. Pengiriman yang dibatalkan tidak dihitung.</p>
    <table class="stats">
        <tr>
            <td><div class="stat"><div class="label">Jagung terkirim</div><div class="value">{{ kg($dist['totals']['qty_kg']) }}</div><div class="muted small">{{ ton($dist['totals']['qty_kg']) }}</div></div></td>
            <td><div class="stat"><div class="label">Pengiriman berangkat</div><div class="value">{{ $dist['totals']['count'] }}</div></div></td>
            <td><div class="stat"><div class="label">Nilai penjualan</div><div class="value">{{ rupiah($dist['totals']['value']) }}</div></div></td>
        </tr>
    </table>
    </div>

    <h3>Status pengiriman</h3>
    <table class="data">
        <thead><tr>@foreach ($deliveries['by_status'] as $row)<th class="right">{{ $row['status']->label() }}</th>@endforeach<th class="right">Total</th></tr></thead>
        <tbody>
            <tr>
                @foreach ($deliveries['by_status'] as $row)<td class="right">{{ $row['count'] }}</td>@endforeach
                <td class="right bold">{{ $deliveries['totals']['count'] }}</td>
            </tr>
        </tbody>
    </table>

    @php
        $breakdowns = [
            ['Per bulan', 'Bulan', $dist['by_month']],
            ['Per kabupaten tujuan', 'Kabupaten', $dist['by_regency']],
            ['Per pelanggan', 'Pelanggan', $dist['by_customer']],
            ['Per kendaraan', 'Kendaraan', $dist['by_vehicle']],
        ];
    @endphp
    <table class="split">
        @foreach (array_chunk($breakdowns, 2) as $pair)
            <tr>
                @foreach ($pair as [$title, $header, $rows])
                    <td class="half">
                        <h3>{{ $title }}</h3>
                        @if ($rows === [])
                            <p class="empty">Belum ada pengiriman.</p>
                        @else
                            <table class="data">
                                <thead><tr><th>{{ $header }}</th><th class="right">Kirim</th><th class="right">Jumlah</th></tr></thead>
                                <tbody>
                                    @foreach ($rows as $row)
                                        <tr><td>{{ $row['label'] }}</td><td class="right">{{ $row['count'] }}</td><td class="right nowrap">{{ kg($row['qty_kg']) }}</td></tr>
                                    @endforeach
                                    <tr class="total"><td>Total</td><td class="right">{{ $dist['totals']['count'] }}</td><td class="right nowrap">{{ kg($dist['totals']['qty_kg']) }}</td></tr>
                                </tbody>
                            </table>
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <h3>Rincian distribusi</h3>
    @if ($dist['rows'] === [])
        <p class="empty">Belum ada jagung yang dikirim dalam periode ini.</p>
    @else
        <table class="data">
            <thead><tr><th>Berangkat</th><th>Pengiriman</th><th>Pesanan</th><th>Pelanggan</th><th>Tujuan</th><th>Kendaraan</th><th class="right">Jumlah</th></tr></thead>
            <tbody>
                @foreach ($dist['rows'] as $row)
                    <tr>
                        <td class="nowrap">{{ tanggal($row['date']) }}</td>
                        <td class="nowrap bold">{{ $row['shipment_code'] }}</td>
                        <td class="nowrap">{{ $row['order_code'] }}</td>
                        <td>{{ $row['customer'] }}</td>
                        <td>{{ $row['regency'] }}</td>
                        <td class="nowrap">{{ $row['vehicle'] }}</td>
                        <td class="right nowrap">{{ kg($row['qty_kg']) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="6">Total</td><td class="right nowrap">{{ kg($dist['totals']['qty_kg']) }}</td></tr>
            </tbody>
        </table>
    @endif

    {{-- Pembayaran --}}
    <div class="keep">
    <h2>Pembayaran</h2>
    <p class="note" style="margin-top: 0;">Uang yang diterima menurut tanggal bayar. Sisa tagihan adalah keadaan per {{ tanggal($pay['as_of']) }}.</p>
    <table class="stats">
        <tr>
            <td><div class="stat"><div class="label">Uang diterima</div><div class="value">{{ rupiah($pay['totals']['amount']) }}</div></div></td>
            <td><div class="stat"><div class="label">Transaksi</div><div class="value">{{ $pay['totals']['count'] }}</div></div></td>
            <td><div class="stat"><div class="label">Sisa tagihan saat ini</div><div class="value" style="color: #8A6210;">{{ rupiah($pay['outstanding']) }}</div><div class="muted small">{{ count($pay['receivables']) }} pesanan</div></div></td>
        </tr>
    </table>
    </div>

    <h3>Rincian pembayaran</h3>
    @if ($pay['rows'] === [])
        <p class="empty">Tidak ada pembayaran dalam periode ini.</p>
    @else
        <table class="data">
            <thead><tr><th>Tanggal bayar</th><th>Pesanan</th><th>Pelanggan</th><th>Bank</th><th>No. referensi</th><th class="right">Jumlah</th></tr></thead>
            <tbody>
                @foreach ($pay['rows'] as $row)
                    <tr>
                        <td class="nowrap">{{ tanggal($row['date']) }}</td>
                        <td class="nowrap bold">{{ $row['order_code'] }}</td>
                        <td>{{ $row['customer'] }}</td>
                        <td>{{ $row['bank'] }}</td>
                        <td>{{ $row['reference'] ?? '—' }}</td>
                        <td class="right nowrap">{{ rupiah($row['amount']) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="5">Total diterima</td><td class="right nowrap">{{ rupiah($pay['totals']['amount']) }}</td></tr>
            </tbody>
        </table>
    @endif

    <h3>Sisa tagihan per pesanan</h3>
    @if ($pay['receivables'] === [])
        <p class="empty">Tidak ada tagihan yang belum lunas.</p>
    @else
        <table class="data">
            <thead><tr><th>Pesanan</th><th>Pelanggan</th><th>Status bayar</th><th class="right">Total</th><th class="right">Dibayar</th><th class="right">Sisa</th></tr></thead>
            <tbody>
                @foreach ($pay['receivables'] as $row)
                    <tr>
                        <td class="nowrap bold">{{ $row['code'] }}</td>
                        <td>{{ $row['customer'] }}</td>
                        <td>{{ $row['payment_status']?->label() }}</td>
                        <td class="right nowrap">{{ rupiah($row['total']) }}</td>
                        <td class="right nowrap">{{ rupiah($row['paid']) }}</td>
                        <td class="right nowrap bold">{{ rupiah($row['balance']) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="5">Total sisa tagihan</td><td class="right nowrap">{{ rupiah($pay['outstanding']) }}</td></tr>
            </tbody>
        </table>
    @endif
</body>
</html>
