{{-- B-02. No price anywhere on this page: the price comes with the admin's offer. --}}
<x-app-layout title="Stok tersedia">
    <x-page-head title="Stok tersedia" help="Jagung pipilan kering yang siap dipesan saat ini.">
        @if (Route::has('buyer.orders.create'))
            <x-slot:actions>
                <x-button variant="primary" icon="plus" :href="route('buyer.orders.create')">Buat pesanan</x-button>
            </x-slot:actions>
        @endif
    </x-page-head>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-stat
            label="Stok tersedia"
            :value="format_id_number($available)"
            unit="kg"
            :hint="ton($available)"
            display
            class="lg:col-span-2"
        >
            <p class="mt-4 flex items-center gap-2 border-t border-line pt-4 text-ink-muted">
                <x-lucide-clock class="size-4 shrink-0" aria-hidden="true" />
                <span>Terakhir diperbarui {{ $updatedAt ? waktu($updatedAt) : '—' }}</span>
            </p>
        </x-stat>

        <x-card title="Cara memesan">
            <ol class="list-decimal space-y-2 pl-5 text-ink-muted">
                <li>Kirim pesanan berisi jumlah (kg), kabupaten tujuan, dan alamat.</li>
                <li>Admin mengirim penawaran harga untuk pesanan Anda.</li>
                <li>Setujui atau tolak penawaran. Stok disiapkan setelah Anda setuju.</li>
                <li>Pantau pengiriman sampai jagung tiba.</li>
            </ol>
            @unless (Route::has('buyer.orders.create'))
                <p class="mt-4 border-t border-line pt-4 text-[13px] text-ink-muted">Pemesanan online segera tersedia. Sementara itu, hubungi admin lewat telepon atau WhatsApp.</p>
            @endunless
        </x-card>
    </div>

    @if ($soldOut)
        <x-flash type="warning" message="Stok sedang habis. Anda tetap bisa menghubungi admin untuk menanyakan jadwal stok berikutnya." />
    @endif
</x-app-layout>
