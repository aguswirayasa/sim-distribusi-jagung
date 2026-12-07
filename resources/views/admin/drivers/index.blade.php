<x-app-layout title="Pengemudi">
    <x-page-head title="Pengemudi" help="Pengemudi yang bisa ditugaskan mengantar pesanan.">
        <x-slot:actions>
            <x-button variant="primary" icon="plus" :href="route('admin.drivers.create')">Tambah pengemudi</x-button>
        </x-slot:actions>
    </x-page-head>

    <x-card :padding="false">
        <form method="GET" action="{{ route('admin.drivers.index') }}" class="flex flex-wrap items-end gap-3 px-6 pt-5 pb-4" role="search">
            <x-input name="q" label="Cari" :value="$search" placeholder="Nama, telepon, atau nomor SIM" class="min-w-0 flex-1 basis-56" />
            <x-select name="status" label="Status" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" :value="$status" placeholder="Semua" class="w-full sm:w-44" />
            <div class="flex gap-2">
                <x-button icon="search">Terapkan</x-button>
                @if ($search !== '' || $status)
                    <x-button variant="ghost" :href="route('admin.drivers.index')">Hapus filter</x-button>
                @endif
            </div>
        </form>

        @if ($drivers->isEmpty())
            <x-empty-state icon="id-card" :title="$search !== '' || $status ? 'Tidak ada pengemudi yang cocok' : 'Belum ada pengemudi'">
                {{ $search !== '' || $status ? 'Ubah pencarian atau filter status.' : 'Tambahkan pengemudi yang mengantar pesanan.' }}
                <x-slot:action>@if ($search !== '' || $status)<x-button variant="ghost" :href="route('admin.drivers.index')">Hapus filter</x-button>@else<x-button :href="route('admin.drivers.create')" icon="plus">Tambah pengemudi</x-button>@endif</x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Nama', 'Telepon', 'Nomor SIM', 'Status', '']">
                @foreach ($drivers as $driver)
                    <tr>
                        <td class="font-bold">{{ $driver->name }}</td>
                        <td>{{ $driver->phone }}</td>
                        <td>{{ $driver->license_number ?? '—' }}</td>
                        <td>
                            <span class="inline-flex flex-wrap justify-end gap-1">
                                @if ($driver->is_active)
                                    <x-chip label="Aktif" chip="success" />
                                @else
                                    <x-chip label="Nonaktif" chip="neutral" />
                                @endif
                                @if ($driver->on_delivery)
                                    <x-chip label="Sedang mengirim" chip="active" />
                                @endif
                            </span>
                        </td>
                        <td class="text-right" data-label="Aksi">
                            <x-button variant="ghost" icon="pencil" :href="route('admin.drivers.edit', $driver)">Ubah</x-button>
                        </td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($drivers->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $drivers->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
