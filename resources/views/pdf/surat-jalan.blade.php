{{--
    A-12 Surat jalan (delivery note), A4 portrait, rendered by dompdf.
    dompdf cannot read the Tailwind tokens or the variable DM Sans woff2, so
    this file uses DejaVu Sans (bundled with dompdf) and the token colours as
    hex: primary #2F6B3D, accent #ABF600, ink #111111, ink-muted #55615A,
    line #DCE2DA, surface-muted #F1F4EE. Keep them in sync with resources/css/app.css.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat jalan {{ $shipment->code }}</title>
    <style>
        @page { margin: 18mm 16mm 16mm; }
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #111111; line-height: 1.4; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .muted { color: #55615A; }
        .small { font-size: 8.5pt; }
        .bold { font-weight: bold; }
        .right { text-align: right; }

        .brand td { vertical-align: middle; }
        .mark { width: 40px; height: 40px; background: #2F6B3D; border-radius: 8px; position: relative; }
        .bar { position: absolute; bottom: 9px; width: 6px; background: #ABF600; border-radius: 2px; }
        .brand-name { font-size: 14pt; font-weight: bold; }

        .title { margin-top: 14px; padding: 12px 0; border-top: 2px solid #2F6B3D; border-bottom: 1px solid #DCE2DA; }
        .title h1 { margin: 0; font-size: 18pt; }
        .code { font-size: 13pt; font-weight: bold; }

        .section { margin-top: 14px; }
        .label { font-size: 8pt; font-weight: bold; color: #55615A; margin-bottom: 2px; }
        .box { border: 1px solid #DCE2DA; border-radius: 6px; padding: 10px 12px; }
        .grid td { padding: 0 6px; }
        .grid td:first-child { padding-left: 0; }
        .grid td:last-child { padding-right: 0; }
        dl { margin: 0; }
        dt { font-size: 8pt; font-weight: bold; color: #55615A; margin-top: 6px; }
        dt:first-child { margin-top: 0; }
        dd { margin: 0; }

        .load th { background: #F1F4EE; font-size: 8.5pt; text-align: left; padding: 7px 10px; border-bottom: 1px solid #DCE2DA; }
        .load th.right { text-align: right; }
        .load td { padding: 9px 10px; border-bottom: 1px solid #DCE2DA; }
        .load .qty { font-size: 13pt; font-weight: bold; }

        .sign td { width: 33.33%; padding: 0 6px; }
        .sign td:first-child { padding-left: 0; }
        .sign td:last-child { padding-right: 0; }
        .sign .box { height: 112px; position: relative; }
        .sign .line { position: absolute; left: 12px; right: 12px; bottom: 26px; border-top: 1px solid #111111; }
        .sign .name { position: absolute; left: 12px; right: 12px; bottom: 9px; text-align: center; font-size: 8.5pt; }

        .footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 7.5pt; color: #55615A; border-top: 1px solid #DCE2DA; padding-top: 4px; }
    </style>
</head>
<body>
    <table class="brand">
        <tr>
            <td style="width: 50px;">
                <div class="mark">
                    <div class="bar" style="left: 8px; height: 12px;"></div>
                    <div class="bar" style="left: 17px; height: 22px;"></div>
                    <div class="bar" style="left: 26px; height: 16px;"></div>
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

    <table class="title">
        <tr>
            <td>
                <h1>Surat jalan</h1>
                <div class="muted small">Bukti pengiriman jagung pipilan kering</div>
            </td>
            <td class="right">
                <div class="code">{{ $shipment->code }}</div>
                <div class="small">Pesanan {{ $order->code }}</div>
                <div class="small muted">Tanggal kirim {{ tanggal($shipment->scheduled_date) }}</div>
            </td>
        </tr>
    </table>

    <table class="grid section">
        <tr>
            <td style="width: 50%;">
                <div class="box">
                    <div class="label">Penerima</div>
                    <div class="bold">{{ $order->customer->name }}</div>
                    @if ($order->customer->business_name)
                        <div>{{ $order->customer->business_name }}</div>
                    @endif
                    <div class="small">Telp. {{ $order->customer->phone }}</div>
                </div>
            </td>
            <td style="width: 50%;">
                <div class="box">
                    <div class="label">Alamat tujuan</div>
                    <div class="bold">Kab. {{ $order->destination_regency }}</div>
                    <div>{!! nl2br(e($order->destination_address)) !!}</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="load section">
        <thead>
            <tr>
                <th style="width: 8%;">No.</th>
                <th>Barang</th>
                <th class="right" style="width: 34%;">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td>
                    Jagung pipilan kering
                    @if ($order->notes)
                        <div class="small muted">Catatan pesanan: {{ $order->notes }}</div>
                    @endif
                </td>
                <td class="right">
                    <span class="qty">{{ kg($order->qty_kg) }}</span><br>
                    <span class="small muted">({{ ton($order->qty_kg) }})</span>
                </td>
            </tr>
        </tbody>
    </table>

    <table class="grid section">
        <tr>
            <td style="width: 50%;">
                <div class="box">
                    <dl>
                        <dt>Kendaraan</dt>
                        <dd class="bold">{{ $shipment->vehicle->plate_number }}</dd>
                        <dd class="small">{{ $shipment->vehicle->type }} · kapasitas {{ kg($shipment->vehicle->capacity_kg) }}</dd>
                    </dl>
                </div>
            </td>
            <td style="width: 50%;">
                <div class="box">
                    <dl>
                        <dt>Pengemudi</dt>
                        <dd class="bold">{{ $shipment->driver->name }}</dd>
                        <dd class="small">Telp. {{ $shipment->driver->phone }}@if ($shipment->driver->license_number) · SIM {{ $shipment->driver->license_number }}@endif</dd>
                    </dl>
                </div>
            </td>
        </tr>
    </table>

    @if ($shipment->notes)
        <div class="section box">
            <div class="label">Catatan pengiriman</div>
            <div>{!! nl2br(e($shipment->notes)) !!}</div>
        </div>
    @endif

    <p class="section small muted">
        Barang di atas telah diserahkan dalam keadaan baik. Penerima mohon memeriksa jumlah sebelum menandatangani.
    </p>

    <table class="sign section">
        <tr>
            <td>
                <div class="box">
                    <div class="label">Pengirim</div>
                    <div class="small muted">{{ $business['name'] ?: 'UD Prasetya' }}</div>
                    <div class="line"></div>
                    <div class="name">{{ $shipment->scheduler?->name ?? 'Nama dan tanda tangan' }}</div>
                </div>
            </td>
            <td>
                <div class="box">
                    <div class="label">Pengemudi</div>
                    <div class="small muted">{{ $shipment->vehicle->plate_number }}</div>
                    <div class="line"></div>
                    <div class="name">{{ $shipment->driver->name }}</div>
                </div>
            </td>
            <td>
                <div class="box">
                    <div class="label">Penerima</div>
                    <div class="small muted">Tanggal terima: ....................</div>
                    <div class="line"></div>
                    <div class="name">{{ $order->customer->name }}</div>
                </div>
            </td>
        </tr>
    </table>

    <div class="footer">
        {{ $shipment->code }} · pesanan {{ $order->code }} · dicetak {{ waktu(now()) }} dari SIM Distribusi Jagung {{ $business['name'] ?: 'UD Prasetya' }}
    </div>
</body>
</html>
