<x-app-layout :title="'Ubah '.$driver->name">
    <x-page-head :title="'Ubah '.$driver->name" :help="$driver->phone">
        <x-slot:actions>
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.drivers.index')">Kembali</x-button>
            @if ($deletable || $driver->is_active)
                <x-button type="button" variant="danger" :icon="$deletable ? 'trash-2' : 'circle-off'" x-data x-on:click="$dispatch('open-modal', 'delete-driver')">
                    {{ $deletable ? 'Hapus' : 'Nonaktifkan' }}
                </x-button>
            @endif
        </x-slot:actions>
    </x-page-head>

    <x-card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.drivers.update', $driver) }}" class="space-y-6">
            @csrf
            @method('PUT')
            @include('admin.drivers._form')

            <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-5">
                <x-button :href="route('admin.drivers.index')">Batal</x-button>
                <x-button variant="primary">Simpan perubahan</x-button>
            </div>
        </form>
    </x-card>

    <x-modal name="delete-driver" :title="$deletable ? 'Hapus pengemudi?' : 'Nonaktifkan pengemudi?'" max-width="md" focusable>
        @if ($deletable)
            <p>{{ $driver->name }} belum pernah mengirim dan akan dihapus permanen.</p>
        @else
            <p>{{ $driver->name }} sudah tercatat di riwayat pengiriman, jadi tidak dihapus. Pengemudi akan dinonaktifkan dan tidak muncul lagi saat menjadwalkan pengiriman.</p>
        @endif
        <form id="delete-driver-form" method="POST" action="{{ route('admin.drivers.destroy', $driver) }}" class="hidden">
            @csrf
            @method('DELETE')
        </form>
        <x-slot:footer>
            <x-button type="button" x-on:click="$dispatch('close')">Batal</x-button>
            <x-button variant="danger" form="delete-driver-form">{{ $deletable ? 'Ya, hapus' : 'Ya, nonaktifkan' }}</x-button>
        </x-slot:footer>
    </x-modal>
</x-app-layout>
