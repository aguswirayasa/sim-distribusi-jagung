<x-app-layout title="Tambah pelanggan">
    <x-page-head title="Tambah pelanggan" help="Untuk pembeli yang memesan lewat telepon atau WhatsApp. Pelanggan ini tidak punya akun login.">
        <x-slot:actions>
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.customers.index')">Kembali</x-button>
        </x-slot:actions>
    </x-page-head>

    <x-card class="max-w-3xl">
        <form method="POST" action="{{ route('admin.customers.store') }}" class="space-y-6">
            @csrf
            @include('admin.customers._form')

            <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-5">
                <x-button variant="secondary" :href="route('admin.customers.index')">Batal</x-button>
                <x-button variant="primary">Simpan pelanggan</x-button>
            </div>
        </form>
    </x-card>
</x-app-layout>
