<x-app-layout title="Tambah pengemudi">
    <x-page-head title="Tambah pengemudi" help="Pengemudi aktif bisa dipilih saat menjadwalkan pengiriman.">
        <x-slot:actions>
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.drivers.index')">Kembali</x-button>
        </x-slot:actions>
    </x-page-head>

    <x-card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.drivers.store') }}" class="space-y-6">
            @csrf
            @include('admin.drivers._form')

            <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-5">
                <x-button :href="route('admin.drivers.index')">Batal</x-button>
                <x-button variant="primary">Simpan pengemudi</x-button>
            </div>
        </form>
    </x-card>
</x-app-layout>
