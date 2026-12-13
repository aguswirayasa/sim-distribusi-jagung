{{-- Laporan, tab Distribusi: kg that left in the period, its breakdowns, and delivery status counts. --}}
@php
    $dist = $report['distribution'];
    $deliveries = $report['deliveries'];
@endphp

<section class="grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Ringkasan distribusi">
    <x-stat label="Jagung terkirim" :value="format_id_number($dist['totals']['qty_kg'])" unit="kg" :hint="ton($dist['totals']['qty_kg'])" />
    <x-stat label="Pengiriman berangkat" :value="$dist['totals']['count']" hint="Menurut tanggal berangkat" />
    <x-stat label="Nilai penjualan" :value="rupiah($dist['totals']['value'])" hint="Nilai pesanan yang sudah dikirim" />
</section>

<x-card title="Status pengiriman">
    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-4">
        @foreach ($deliveries['by_status'] as $row)
            <li class="flex items-center justify-between gap-3 rounded-md border border-line px-4 py-3">
                <x-chip :status="$row['status']" />
                <span class="text-lg font-bold tabular">{{ $row['count'] }}</span>
            </li>
        @endforeach
        <li class="flex items-center justify-between gap-3 rounded-md bg-surface-muted px-4 py-3">
            <span class="font-bold">Total</span>
            <span class="text-lg font-bold tabular">{{ $deliveries['totals']['count'] }}</span>
        </li>
    </ul>
    <p class="mt-3 text-[13px] text-ink-muted">Pengiriman yang berangkat dalam periode ini, atau yang dijadwalkan dalam periode ini dan belum berangkat. Pengiriman yang dibatalkan tidak dihitung.</p>
</x-card>

<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
    @include('admin.reports.partials.breakdown', ['title' => 'Per bulan', 'header' => 'Bulan', 'rows' => $dist['by_month'], 'total' => $dist['totals']])
    @include('admin.reports.partials.breakdown', ['title' => 'Per kabupaten tujuan', 'header' => 'Kabupaten', 'rows' => $dist['by_regency'], 'total' => $dist['totals']])
    @include('admin.reports.partials.breakdown', ['title' => 'Per pelanggan', 'header' => 'Pelanggan', 'rows' => $dist['by_customer'], 'total' => $dist['totals']])
    @include('admin.reports.partials.breakdown', ['title' => 'Per kendaraan', 'header' => 'Kendaraan', 'rows' => $dist['by_vehicle'], 'total' => $dist['totals']])
</div>

<x-card title="Rincian distribusi" :padding="false">
    @if ($dist['rows'] === [])
        <x-empty-state icon="truck" title="Belum ada jagung yang dikirim dalam periode ini">
            Jumlah tercatat saat pengiriman ditandai berangkat.
            <x-slot:action><x-button :href="route('admin.shipments.index')" icon="truck">Lihat pengiriman</x-button></x-slot:action>
            </x-empty-state>
    @else
        <x-data-table :headers="['Berangkat', 'Pengiriman', 'Pelanggan', 'Tujuan', 'Kendaraan', 'Pengemudi', ['label' => 'Jumlah', 'align' => 'right']]">
            @foreach ($dist['rows'] as $row)
                <tr>
                    <td class="whitespace-nowrap">{{ tanggal($row['date']) }}</td>
                    <td class="whitespace-nowrap">
                        <span class="font-bold">{{ $row['shipment_code'] }}</span>
                        <span class="block text-[13px] text-ink-muted">{{ $row['order_code'] }}</span>
                    </td>
                    <td>{{ $row['customer'] }}</td>
                    <td>{{ $row['regency'] }}</td>
                    <td class="whitespace-nowrap">{{ $row['vehicle'] }}</td>
                    <td>{{ $row['driver'] }}</td>
                    <td class="text-right whitespace-nowrap">{{ kg($row['qty_kg']) }}</td>
                </tr>
            @endforeach
            <tr class="font-bold">
                <td colspan="6" class="max-md:hidden!">Total</td>
                <td class="text-right whitespace-nowrap" data-label="Total">{{ kg($dist['totals']['qty_kg']) }}</td>
            </tr>
        </x-data-table>
    @endif
</x-card>
