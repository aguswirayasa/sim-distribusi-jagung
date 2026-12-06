<x-app-layout :title="'Ubah '.$vehicle->plate_number">
    <x-page-head :title="'Ubah '.$vehicle->plate_number" :help="$vehicle->type">
        <x-slot:actions>
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.vehicles.index')">Kembali</x-button>
            @if ($deletable || $vehicle->is_active)
                <x-button type="button" variant="danger" :icon="$deletable ? 'trash-2' : 'circle-off'" x-data x-on:click="$dispatch('open-modal', 'delete-vehicle')">
                    {{ $deletable ? 'Hapus' : 'Nonaktifkan' }}
                </x-button>
            @endif
        </x-slot:actions>
    </x-page-head>

    <x-card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.vehicles.update', $vehicle) }}" class="space-y-6">
            @csrf
            @method('PUT')
            @include('admin.vehicles._form')

            <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-5">
                <x-button :href="route('admin.vehicles.index')">Batal</x-button>
                <x-button variant="primary">Simpan perubahan</x-button>
            </div>
        </form>
    </x-card>

    <x-modal name="delete-vehicle" :title="$deletable ? 'Hapus kendaraan?' : 'Nonaktifkan kendaraan?'" max-width="md" focusable>
        @if ($deletable)
            <p>Kendaraan {{ $vehicle->plate_number }} belum pernah dipakai mengirim dan akan dihapus permanen.</p>
        @else
            <p>Kendaraan {{ $vehicle->plate_number }} sudah tercatat di riwayat pengiriman, jadi tidak dihapus. Kendaraan akan dinonaktifkan dan tidak muncul lagi saat menjadwalkan pengiriman.</p>
        @endif
        <form id="delete-vehicle-form" method="POST" action="{{ route('admin.vehicles.destroy', $vehicle) }}" class="hidden">
            @csrf
            @method('DELETE')
        </form>
        <x-slot:footer>
            <x-button type="button" x-on:click="$dispatch('close')">Batal</x-button>
            <x-button variant="danger" form="delete-vehicle-form">{{ $deletable ? 'Ya, hapus' : 'Ya, nonaktifkan' }}</x-button>
        </x-slot:footer>
    </x-modal>
</x-app-layout>
