<x-app-layout title="Dasbor">
    <x-page-head title="Dasbor" help="Ringkasan stok, pesanan, dan pengiriman akan tampil di sini." />

    <x-card>
        <x-empty-state icon="layout-dashboard" title="Selamat datang, {{ auth()->user()->name }}">
            Dasbor ini masih kosong. Menu lain muncul di samping saat fiturnya siap.
        </x-empty-state>
    </x-card>
</x-app-layout>
