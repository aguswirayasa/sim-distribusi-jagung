<x-app-layout title="Tambah kendaraan">
    <x-page-head title="Tambah kendaraan" help="Plat nomor harus unik.">
        <x-slot:actions>
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.vehicles.index')">Kembali</x-button>
        </x-slot:actions>
    </x-page-head>

    <x-card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.vehicles.store') }}" class="space-y-6">
            @csrf
            @include('admin.vehicles._form')

            <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-5">
                <x-button :href="route('admin.vehicles.index')">Batal</x-button>
                <x-button variant="primary">Simpan kendaraan</x-button>
            </div>
        </form>
    </x-card>
</x-app-layout>
