{{-- A-04 Pesanan. Orders that need an offer come first, as a count and a one-click filter. --}}
<x-app-layout title="Pesanan">
    <x-page-head title="Pesanan" help="Pesanan dari pembeli. Kirim penawaran harga untuk pesanan yang menunggu." />

    @php($awaitingActive = ($filters['status'] ?? null) === \App\Http\Controllers\Admin\OrderController::AWAITING_OFFER)
    <a
        href="{{ route('admin.orders.index', $awaitingActive ? [] : ['status' => \App\Http\Controllers\Admin\OrderController::AWAITING_OFFER]) }}"
        @class([
            'card flex flex-wrap items-center justify-between gap-3 p-5! transition-colors hover:bg-surface-muted',
            'border-warning/30! bg-maize-soft!' => $awaitingActive,
        ])
    >
        <span class="flex items-center gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-maize-soft text-warning" aria-hidden="true">
                <x-lucide-hand-coins class="size-5" />
            </span>
            <span>
                <span class="block text-[13px] font-bold text-ink-muted">Perlu penawaran</span>
                <span class="block text-2xl font-bold tabular">{{ $awaitingActive ? $orders->total() : $awaitingOffer }} pesanan</span>
            </span>
        </span>
        <span class="text-sm font-bold text-primary">{{ $awaitingActive ? 'Tampilkan semua pesanan' : 'Tampilkan yang perlu penawaran' }}</span>
    </a>

    <x-card title="Daftar pesanan" :padding="false">
        <form method="GET" action="{{ route('admin.orders.index') }}" class="grid gap-3 px-6 pb-4 sm:grid-cols-2 lg:grid-cols-[repeat(5,minmax(0,1fr))_auto] lg:items-end">
            <x-select name="status" label="Status" :options="[\App\Http\Controllers\Admin\OrderController::AWAITING_OFFER => 'Perlu penawaran'] + $statuses" :value="$filters['status'] ?? null" placeholder="Semua status" />
            <x-select name="kabupaten" label="Kabupaten" :options="$regencies" :value="$filters['kabupaten'] ?? null" placeholder="Semua kabupaten" />
            <x-select name="pelanggan" label="Pelanggan" :options="$customers" :value="$filters['pelanggan'] ?? null" placeholder="Semua pelanggan" />
            <x-input name="dari" label="Dari tanggal" type="date" :value="$filters['dari'] ?? null" />
            <x-input name="sampai" label="Sampai tanggal" type="date" :value="$filters['sampai'] ?? null" />
            <div class="flex gap-2">
                <x-button icon="funnel">Terapkan</x-button>
                @if (array_filter($filters) || $filterInvalid)
                    <x-button variant="ghost" :href="route('admin.orders.index')">Hapus filter</x-button>
                @endif
            </div>
        </form>

        @if ($filterInvalid)
            <x-flash type="warning" message="Sebagian filter tidak valid dan diabaikan. Periksa pilihan dan rentang tanggal." class="mx-6 mb-4" />
        @endif

        @if ($orders->isEmpty())
            <x-empty-state icon="clipboard-list" title="Tidak ada pesanan">
                {{ array_filter($filters) ? 'Tidak ada pesanan yang cocok dengan filter ini.' : 'Pesanan dari pembeli akan muncul di sini.' }}
                <x-slot:action>@if (array_filter($filters))<x-button variant="ghost" :href="route('admin.orders.index')">Hapus filter</x-button>@else<x-button :href="route('admin.customers.index')" icon="users">Lihat pelanggan</x-button>@endif</x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Pesanan', 'Tanggal', 'Pelanggan', 'Tujuan', ['label' => 'Jumlah', 'align' => 'right'], ['label' => 'Total', 'align' => 'right'], 'Status']">
                @foreach ($orders as $order)
                    <tr>
                        <td class="font-bold"><a href="{{ route('admin.orders.show', $order) }}" class="text-primary hover:underline">{{ $order->code }}</a></td>
                        <td>{{ tanggal($order->created_at) }}</td>
                        <td class="max-w-56 truncate max-md:max-w-none">{{ $order->customer->displayName() }}</td>
                        <td>{{ $order->destination_regency }}</td>
                        <td class="text-right">{{ kg($order->qty_kg) }}</td>
                        <td class="text-right">{{ $order->status->hasDealPrice() ? rupiah($order->total_amount) : '—' }}</td>
                        <td><x-chip :status="$order->status" /></td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($orders->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $orders->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
