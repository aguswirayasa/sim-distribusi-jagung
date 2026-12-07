{{-- Laporan, tab Pesanan: orders submitted in the period, by status. --}}
@php($orders = $report['orders'])

<section class="grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Ringkasan pesanan">
    <x-stat label="Pesanan masuk" :value="$orders['totals']['count']" hint="Dibuat dalam periode ini" />
    <x-stat label="Jumlah dipesan" :value="format_id_number($orders['totals']['qty_kg'])" unit="kg" :hint="ton($orders['totals']['qty_kg'])" />
    <x-stat label="Nilai kesepakatan" :value="rupiah($orders['totals']['value'])" hint="Pesanan yang disetujui, tanpa yang dibatalkan" />
</section>

<x-card title="Per status" :padding="false">
    <x-data-table :headers="['Status', ['label' => 'Pesanan', 'align' => 'right'], ['label' => 'Jumlah', 'align' => 'right'], ['label' => 'Nilai', 'align' => 'right']]">
        @foreach ($orders['by_status'] as $row)
            <tr>
                <td><x-chip :status="$row['status']" /></td>
                <td class="text-right">{{ $row['count'] }}</td>
                <td class="text-right whitespace-nowrap">{{ kg($row['qty_kg']) }}</td>
                <td class="text-right whitespace-nowrap">{{ $row['value'] === null ? '—' : rupiah($row['value']) }}</td>
            </tr>
        @endforeach
        <tr class="font-bold">
            <td data-label="Total"><span class="max-md:hidden">Total</span></td>
            <td class="text-right">{{ $orders['totals']['count'] }}</td>
            <td class="text-right whitespace-nowrap">{{ kg($orders['totals']['qty_kg']) }}</td>
            <td class="text-right whitespace-nowrap">{{ rupiah($orders['totals']['value']) }}</td>
        </tr>
    </x-data-table>
</x-card>

<x-card title="Rincian pesanan" :padding="false">
    @if ($orders['rows'] === [])
        <x-empty-state icon="clipboard-list" title="Tidak ada pesanan dalam periode ini">
            Pilih periode lain untuk melihat pesanan.
            <x-slot:action><x-button :href="route('admin.orders.index')" icon="clipboard-list">Lihat pesanan</x-button></x-slot:action>
            </x-empty-state>
    @else
        <x-data-table :headers="['Tanggal', 'Pesanan', 'Pelanggan', 'Tujuan', ['label' => 'Jumlah', 'align' => 'right'], 'Status', ['label' => 'Nilai', 'align' => 'right']]">
            @foreach ($orders['rows'] as $row)
                <tr>
                    <td class="whitespace-nowrap">{{ tanggal($row['date']) }}</td>
                    <td class="font-bold whitespace-nowrap">{{ $row['code'] }}</td>
                    <td>{{ $row['customer'] }}</td>
                    <td>{{ $row['regency'] }}</td>
                    <td class="text-right whitespace-nowrap">{{ kg($row['qty_kg']) }}</td>
                    <td><x-chip :status="$row['status']" /></td>
                    <td class="text-right whitespace-nowrap">{{ $row['value'] === null ? '—' : rupiah($row['value']) }}</td>
                </tr>
            @endforeach
        </x-data-table>
    @endif
</x-card>
