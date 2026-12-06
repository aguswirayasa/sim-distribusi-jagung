<x-app-layout title="Ubah pelanggan">
    <x-page-head title="Ubah pelanggan" :help="$customer->name">
        <x-slot:actions>
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.customers.show', $customer)">Kembali</x-button>
        </x-slot:actions>
    </x-page-head>

    <x-card class="max-w-3xl">
        @if ($customer->user_id)
            <x-flash type="info" message="Pelanggan ini punya akun pembeli. Pembeli juga dapat mengubah data ini dari halaman profilnya. Mengubah nama di sini juga mengubah nama akun pembeli." class="mb-6" />
        @endif

        <form method="POST" action="{{ route('admin.customers.update', $customer) }}" class="space-y-6">
            @csrf
            @method('PUT')
            @include('admin.customers._form')

            <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-5">
                <x-button variant="secondary" :href="route('admin.customers.show', $customer)">Batal</x-button>
                <x-button variant="primary">Simpan perubahan</x-button>
            </div>
        </form>
    </x-card>
</x-app-layout>
