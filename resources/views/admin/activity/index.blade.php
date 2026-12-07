{{-- A-14 Log aktivitas: the entries App\Listeners\LogActivity writes, newest first, with filters. --}}
@php
    $chips = [App\Listeners\LogActivity::ORDERS => 'neutral', App\Listeners\LogActivity::SHIPMENTS => 'active', App\Listeners\LogActivity::PAYMENTS => 'success', App\Listeners\LogActivity::STOCK => 'neutral'];
    $filtered = collect($filters)->filter()->isNotEmpty();
@endphp

<x-app-layout title="Log aktivitas">
    <x-page-head title="Log aktivitas" help="Siapa mengubah apa, dan kapan: stok, penawaran, persetujuan, pengiriman, dan pembayaran." />

    <x-card :padding="false">
        <form method="GET" action="{{ route('admin.activity.index') }}" class="grid grid-cols-1 items-end gap-3 px-6 pt-5 pb-4 sm:grid-cols-2 lg:flex lg:flex-wrap">
            <x-select name="kategori" label="Kategori" :options="$categories" :value="$filters['kategori'] ?? null" placeholder="Semua kategori" class="lg:w-44" />
            <x-select name="oleh" label="Oleh" :options="$users" :value="$filters['oleh'] ?? null" placeholder="Semua pengguna" class="lg:w-56" />
            <x-input name="pesanan" label="Kode pesanan" :value="$filters['pesanan'] ?? null" placeholder="ORD-2612-0001" class="lg:w-44" />
            <x-input name="dari" label="Dari" type="date" :value="$filters['dari'] ?? null" class="lg:w-40" />
            <x-input name="sampai" label="Sampai" type="date" :value="$filters['sampai'] ?? null" class="lg:w-40" />
            <div class="flex gap-2">
                <x-button icon="funnel">Terapkan</x-button>
                @if ($filtered || $filterInvalid)
                    <x-button variant="ghost" :href="route('admin.activity.index')">Hapus filter</x-button>
                @endif
            </div>
        </form>

        @if ($filterInvalid)
            <x-flash type="warning" message="Sebagian filter tidak valid dan diabaikan." class="mx-6 mb-4" />
        @endif

        @if ($activities->isEmpty())
            <x-empty-state icon="history" :title="$filtered ? 'Tidak ada aktivitas yang cocok' : 'Belum ada aktivitas'">
                {{ $filtered ? 'Ubah atau hapus filter untuk melihat aktivitas lain.' : 'Stok, penawaran, pengiriman, dan pembayaran akan tercatat di sini.' }}
                <x-slot:action>@if ($filtered)<x-button variant="ghost" :href="route('admin.activity.index')">Hapus filter</x-button>@else<x-button :href="route('admin.orders.index')" icon="clipboard-list">Lihat pesanan</x-button>@endif</x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Waktu', 'Kategori', 'Aktivitas', 'Oleh']">
                @foreach ($activities as $activity)
                    <tr>
                        <td class="whitespace-nowrap">{{ waktu($activity->created_at) }}</td>
                        <td><x-chip :chip="$chips[$activity->log_name] ?? 'neutral'" :label="$categories[$activity->log_name] ?? $activity->log_name" /></td>
                        <td class="max-md:text-right">
                            {{-- One element, so the stacked phone row keeps the text and its link together. --}}
                            <span>
                            {{ $activity->description }}
                            @if ($activity->subject instanceof App\Models\Order)
                                <a href="{{ route('admin.orders.show', $activity->subject) }}" class="ml-1 text-[13px] font-bold whitespace-nowrap text-primary hover:underline">Lihat pesanan</a>
                            @elseif ($activity->subject instanceof App\Models\StockMovement)
                                <a href="{{ route('admin.stock.index') }}" class="ml-1 text-[13px] font-bold whitespace-nowrap text-primary hover:underline">Lihat persediaan</a>
                            @endif
                            </span>
                        </td>
                        <td>{{ $activity->causer?->name ?? 'Sistem' }}</td>
                    </tr>
                @endforeach
            </x-data-table>
            <div class="px-6 pb-5">{{ $activities->links() }}</div>
        @endif
    </x-card>
</x-app-layout>
