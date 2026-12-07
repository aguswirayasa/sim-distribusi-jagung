{{-- Laporan, tab Pembayaran: cash received in the period (by paid_at), and today's receivables. --}}
@php($pay = $report['payments'])

<section class="grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Ringkasan pembayaran">
    <x-stat label="Uang diterima" :value="rupiah($pay['totals']['amount'])" hint="Menurut tanggal bayar" />
    <x-stat label="Transaksi" :value="$pay['totals']['count']" hint="Pembayaran yang dicatat" />
    <x-stat label="Sisa tagihan saat ini" :value="rupiah($pay['outstanding'])" :hint="'Per '.tanggal($pay['as_of']).' · '.count($pay['receivables']).' pesanan'" />
</section>

<x-card title="Per pelanggan" :padding="false">
    @if ($pay['by_customer'] === [])
        <p class="px-6 pb-5 text-ink-muted">Belum ada pembayaran dalam periode ini.</p>
    @else
        <x-data-table :headers="['Pelanggan', ['label' => 'Transaksi', 'align' => 'right'], ['label' => 'Diterima', 'align' => 'right']]">
            @foreach ($pay['by_customer'] as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="text-right">{{ $row['count'] }}</td>
                    <td class="text-right whitespace-nowrap">{{ rupiah($row['amount']) }}</td>
                </tr>
            @endforeach
            <tr class="font-bold">
                <td data-label="Total"><span class="max-md:hidden">Total</span></td>
                <td class="text-right">{{ $pay['totals']['count'] }}</td>
                <td class="text-right whitespace-nowrap">{{ rupiah($pay['totals']['amount']) }}</td>
            </tr>
        </x-data-table>
    @endif
</x-card>

<x-card title="Rincian pembayaran" :padding="false">
    @if ($pay['rows'] === [])
        <x-empty-state icon="wallet" title="Tidak ada pembayaran dalam periode ini">
            Pembayaran dicatat di menu Pembayaran.
            <x-slot:action><x-button :href="route('admin.payments.index')" icon="wallet">Buka pembayaran</x-button></x-slot:action>
            </x-empty-state>
    @else
        <x-data-table :headers="['Tanggal bayar', 'Pesanan', 'Pelanggan', 'Bank', 'No. referensi', ['label' => 'Jumlah', 'align' => 'right']]">
            @foreach ($pay['rows'] as $row)
                <tr>
                    <td class="whitespace-nowrap">{{ tanggal($row['date']) }}</td>
                    <td class="font-bold whitespace-nowrap">{{ $row['order_code'] }}</td>
                    <td>{{ $row['customer'] }}</td>
                    <td>{{ $row['bank'] }}</td>
                    <td>{{ $row['reference'] ?? '—' }}</td>
                    <td class="text-right whitespace-nowrap">{{ rupiah($row['amount']) }}</td>
                </tr>
            @endforeach
        </x-data-table>
    @endif
</x-card>

<x-card title="Sisa tagihan per pesanan" :padding="false">
    <p class="-mt-2 px-6 pb-4 text-[13px] text-ink-muted">Keadaan per {{ tanggal($pay['as_of']) }}, tidak tergantung periode. Pesanan yang dibatalkan tidak dihitung.</p>
    @if ($pay['receivables'] === [])
        <x-empty-state icon="circle-check" title="Tidak ada tagihan yang belum lunas" />
    @else
        <x-data-table :headers="['Pesanan', 'Pelanggan', 'Status bayar', ['label' => 'Total', 'align' => 'right'], ['label' => 'Dibayar', 'align' => 'right'], ['label' => 'Sisa', 'align' => 'right']]">
            @foreach ($pay['receivables'] as $row)
                <tr>
                    <td class="font-bold whitespace-nowrap">{{ $row['code'] }}</td>
                    <td>{{ $row['customer'] }}</td>
                    <td><x-chip :status="$row['payment_status']" /></td>
                    <td class="text-right whitespace-nowrap">{{ rupiah($row['total']) }}</td>
                    <td class="text-right whitespace-nowrap">{{ rupiah($row['paid']) }}</td>
                    <td class="text-right font-bold whitespace-nowrap">{{ rupiah($row['balance']) }}</td>
                </tr>
            @endforeach
            <tr class="font-bold">
                <td colspan="5" class="max-md:hidden!">Total sisa tagihan</td>
                <td class="text-right whitespace-nowrap" data-label="Total sisa tagihan">{{ rupiah($pay['outstanding']) }}</td>
            </tr>
        </x-data-table>
    @endif
</x-card>
