<x-app-layout title="Kendaraan">
    <x-page-head title="Kendaraan" help="Armada yang dipakai untuk mengirim jagung ke pembeli.">
        <x-slot:actions>
            <x-button variant="primary" icon="plus" :href="route('admin.vehicles.create')">Tambah kendaraan</x-button>
        </x-slot:actions>
    </x-page-head>

    <x-card :padding="false">
        <form method="GET" action="{{ route('admin.vehicles.index') }}" class="flex flex-wrap items-end gap-3 px-6 pt-5 pb-4" role="search">
            <x-input name="q" label="Cari" :value="$search" placeholder="Plat nomor atau jenis" class="min-w-0 flex-1 basis-56" />
            <x-select name="status" label="Status" :options="['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']" :value="$status" placeholder="Semua" class="w-full sm:w-44" />
            <div class="flex gap-2">
                <x-button icon="search">Terapkan</x-button>
                @if ($search !== '' || $status)
                    <x-button variant="ghost" :href="route('admin.vehicles.index')">Hapus filter</x-button>
                @endif
            </div>
        </form>

        @if ($vehicles->isEmpty())
            <x-empty-state icon="truck" :title="$search !== '' || $status ? 'Tidak ada kendaraan yang cocok' : 'Belum ada kendaraan'">
                {{ $search !== '' || $status ? 'Ubah pencarian atau filter status.' : 'Tambahkan truk yang dipakai untuk pengiriman.' }}
                <x-slot:action>@if ($search !== '' || $status)<x-button variant="ghost" :href="route('admin.vehicles.index')">Hapus filter</x-button>@else<x-button :href="route('admin.vehicles.create')" icon="plus">Tambah kendaraan</x-button>@endif</x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Plat nomor', 'Jenis', ['label' => 'Kapasitas', 'align' => 'right'], 'Status', '']">
                @foreach ($vehicles as $vehicle)
                    <tr>
                        <td class="font-bold">{{ $vehicle->plate_number }}</td>
                        <td>{{ $vehicle->type }}</td>
                        <td class="text-right">{{ kg($vehicle->capacity_kg) }}</td>
                        <td>
                            <span class="inline-flex flex-wrap justify-end gap-1">
                                @if ($vehicle->is_active)
                                    <x-chip label="Aktif" chip="success" />
                                @else
                                    <x-chip label="Nonaktif" chip="neutral" />
                                @endif
                                @if ($vehicle->on_delivery)
                                    <x-chip label="Sedang mengirim" chip="active" />
                                @endif
                            </span>
                        </td>
                        <td class="text-right" data-label="Aksi">
                            <x-button variant="ghost" icon="pencil" :href="route('admin.vehicles.edit', $vehicle)">Ubah</x-button>
                        </td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($vehicles->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $vehicles->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
