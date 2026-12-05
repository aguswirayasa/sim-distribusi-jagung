<x-app-layout>
    <x-slot name="header">
        <h2 class="text-2xl font-bold">Dasbor</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="card">Selamat datang, {{ auth()->user()->name }}. Penawaran dan pengiriman Anda akan tampil di sini.</div>
        </div>
    </div>
</x-app-layout>
