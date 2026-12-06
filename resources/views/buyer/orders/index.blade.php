{{-- B-04 Pesanan saya. No price is shown before a deal: only agreed totals appear. --}}
@php($buyer = App\Enums\Role::Pembeli)
<x-app-layout title="Pesanan saya">
    <x-page-head title="Pesanan saya" help="Semua pesanan Anda beserta statusnya.">
        <x-slot:actions>
            <x-button variant="primary" icon="plus" :href="route('buyer.orders.create')">Buat pesanan</x-button>
        </x-slot:actions>
    </x-page-head>

    <nav aria-label="Status pesanan" class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
        <ul class="flex gap-2 pb-1">
            @foreach ($tabs as $key => $item)
                <li class="shrink-0">
                    <a
                        href="{{ route('buyer.orders.index', $key === 'semua' ? [] : ['status' => $key]) }}"
                        @class([
                            'inline-flex min-h-[38px] items-center gap-2 rounded-full border px-4 text-sm font-bold whitespace-nowrap',
                            'border-primary/20 bg-primary-soft text-ink' => $tab === $key,
                            'border-line bg-surface text-ink-muted hover:bg-surface-muted hover:text-ink' => $tab !== $key,
                        ])
                        @if ($tab === $key) aria-current="page" @endif
                    >
                        {{ $item['label'] }}
                        <span @class(['tabular text-xs', $key === 'perlu-respons' && $item['count'] > 0 ? 'chip-attention' : 'text-ink-muted'])>{{ $item['count'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <x-card :padding="false">
        @if ($orders->isEmpty())
            <x-empty-state icon="clipboard-list" :title="$tab === 'semua' ? 'Belum ada pesanan' : 'Tidak ada pesanan di status ini'">
                Pesan jagung dengan mengisi jumlah dan alamat tujuan. Admin akan mengirim penawaran harga.
                <x-slot:action><x-button icon="plus" :href="route('buyer.orders.create')">Buat pesanan</x-button></x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Pesanan', 'Tanggal pesan', 'Tujuan', ['label' => 'Jumlah', 'align' => 'right'], ['label' => 'Total', 'align' => 'right'], 'Status', '']">
                @foreach ($orders as $order)
                    <tr>
                        <td class="font-bold"><a href="{{ route('buyer.orders.show', $order) }}" class="text-primary hover:underline">{{ $order->code }}</a></td>
                        <td>{{ tanggal($order->created_at) }}</td>
                        <td>{{ $order->destination_regency }}</td>
                        <td class="text-right">{{ kg($order->qty_kg) }}</td>
                        <td class="text-right">{{ $order->status->hasDealPrice() ? rupiah($order->total_amount) : '—' }}</td>
                        <td><x-chip :status="$order->status" :for="$buyer" :label="$order->status->labelFor($buyer)" /></td>
                        <td class="text-right">
                            <x-button variant="ghost" :href="route('buyer.orders.show', $order)" aria-label="Lihat {{ $order->code }}">Lihat</x-button>
                        </td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($orders->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $orders->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
