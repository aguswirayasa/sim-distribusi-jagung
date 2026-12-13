<x-app-layout title="Pelanggan">
    <x-page-head title="Pelanggan" help="Pembeli yang mendaftar sendiri dan pembeli yang dicatat admin.">
        <x-slot:actions>
            <x-button variant="primary" icon="plus" :href="route('admin.customers.create')">Tambah pelanggan</x-button>
        </x-slot:actions>
    </x-page-head>

    <x-card :padding="false">
        <form method="GET" action="{{ route('admin.customers.index') }}" class="flex flex-wrap items-end gap-3 px-6 pt-5 pb-4" role="search">
            <x-input name="q" label="Cari pelanggan" :value="$search" placeholder="Nama, usaha, telepon, atau kabupaten" class="min-w-0 flex-1 basis-64" />
            <div class="flex gap-2">
                <x-button icon="search">Cari</x-button>
                @if ($search !== '')
                    <x-button variant="ghost" :href="route('admin.customers.index')">Hapus filter</x-button>
                @endif
            </div>
        </form>

        @if ($customers->isEmpty())
            <x-empty-state icon="users" :title="$search !== '' ? 'Tidak ada pelanggan yang cocok' : 'Belum ada pelanggan'">
                {{ $search !== '' ? 'Coba kata kunci lain.' : 'Pelanggan muncul di sini setelah mendaftar atau ditambahkan admin.' }}
                <x-slot:action>@if ($search !== '')<x-button variant="ghost" :href="route('admin.customers.index')">Hapus pencarian</x-button>@else<x-button :href="route('admin.customers.create')" icon="plus">Tambah pelanggan</x-button>@endif</x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Pelanggan', 'Telepon', 'Kabupaten', ['label' => 'Pesanan', 'align' => 'right'], 'Akun', '']">
                @foreach ($customers as $customer)
                    <tr>
                        <td>
                            <div class="min-w-0 max-md:text-right">
                                <a href="{{ route('admin.customers.show', $customer) }}" class="font-bold text-primary hover:underline">{{ $customer->name }}</a>
                                @if ($customer->business_name)
                                    <span class="block text-[13px] text-ink-muted">{{ $customer->business_name }}</span>
                                @endif
                            </div>
                        </td>
                        <td>{{ $customer->phone }}</td>
                        <td>{{ $customer->regency }}</td>
                        <td class="text-right">{{ $customer->orders_count }}</td>
                        <td>
                            @if ($customer->user_id)
                                <x-chip label="Akun pembeli" chip="success" />
                            @else
                                <x-chip label="Dicatat admin" chip="neutral" />
                            @endif
                        </td>
                        <td class="text-right" data-label="Aksi">
                            <x-button variant="ghost" :href="route('admin.customers.show', $customer)">Lihat</x-button>
                        </td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($customers->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $customers->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
