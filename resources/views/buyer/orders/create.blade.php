{{-- B-03 Buat pesanan. No price here: the admin sends an offer after the order arrives. --}}
<x-app-layout title="Buat pesanan">
    <x-page-head title="Buat pesanan" help="Isi jumlah dan tujuan pengiriman. Harga dikirim admin sebagai penawaran setelah pesanan masuk." />

    @if ($customer === null)
        <x-flash type="warning" message="Lengkapi profil Anda (telepon, kabupaten, dan alamat) sebelum membuat pesanan." />
        <x-button :href="route('profile.edit')" icon="circle-user">Lengkapi profil</x-button>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            <x-card class="lg:col-span-2">
                <form method="POST" action="{{ route('buyer.orders.store') }}" class="grid gap-4 md:grid-cols-2">
                    @csrf
                    {{-- Text, not number: ParsesIndonesianNumbers takes "8.000" and "1.250,5", which a number input cannot hold (as the admin price field, PR #5). --}}
                    <x-input name="qty_kg" label="Jumlah" inputmode="decimal" autocomplete="off" suffix="kg" help="Dalam kilogram, mis. 8.000 untuk 8 ton." required class="md:col-span-2" />
                    <x-select name="destination_regency" label="Kabupaten tujuan" :options="array_combine($regencies, $regencies)" :value="in_array($customer->regency, $regencies, true) ? $customer->regency : null" placeholder="Pilih kabupaten" required />
                    <x-input name="requested_date" label="Tanggal kirim yang diinginkan" type="date" :min="today()->toDateString()" help="Opsional. Jadwal pasti ditentukan admin." />
                    <x-textarea name="destination_address" label="Alamat tujuan" :value="$customer->address" rows="3" help="Diisi dari profil Anda; ubah bila tujuannya berbeda." required class="md:col-span-2" />
                    <x-textarea name="notes" label="Catatan" rows="2" placeholder="mis. bongkar di gudang belakang" class="md:col-span-2" />
                    <div class="flex flex-wrap justify-end gap-2 md:col-span-2">
                        <x-button :href="route('buyer.orders.index')">Batal</x-button>
                        <x-button variant="primary" icon="send">Kirim pesanan</x-button>
                    </div>
                </form>
            </x-card>

            <x-card title="Setelah pesanan dikirim">
                <ol class="list-decimal space-y-2 pl-5 text-ink-muted">
                    <li>Pesanan berstatus <b class="text-ink">Menunggu penawaran</b>. Stok belum disiapkan.</li>
                    <li>Admin mengirim harga per kg dan totalnya.</li>
                    <li>Anda menyetujui atau menolak penawaran. Stok disiapkan setelah Anda setuju.</li>
                </ol>
                <p class="mt-4 border-t border-line pt-4 text-[13px] text-ink-muted">Anda dapat membatalkan pesanan selama penawaran belum disetujui.</p>
            </x-card>
        </div>
    @endif
</x-app-layout>
