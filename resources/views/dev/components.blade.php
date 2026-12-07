{{-- Component gallery (T0.4). Local environment only: GET /_components. --}}
<x-app-layout title="Komponen">
    <x-page-head title="Komponen" help="Semua komponen Blade dalam satu halaman, untuk dicek sebelum dipakai.">
        <x-chip label="DATA DEMO" />
        <x-slot:actions>
            <x-button icon="plus">Catat stok masuk</x-button>
            <x-button variant="primary" icon="truck">Jadwalkan pengiriman</x-button>
        </x-slot:actions>
    </x-page-head>

    <x-flash type="success" message="Kendaraan DR 0000 XX berhasil disimpan." />
    <x-flash type="error" message="Stok tersedia tidak cukup untuk pesanan ini." />
    <x-flash type="warning" message="Stok menipis: di bawah batas 10.000 kg." />
    <x-flash type="info" message="Pembayaran dicatat di luar aplikasi melalui transfer bank." />

    <section class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <x-stat class="lg:col-span-2" label="Stok tersedia" value="42.500" unit="kg" hint="42,5 ton siap dijual" display>
            <dl class="mt-6 grid grid-cols-2 gap-4 border-t border-line pt-4 tabular">
                <div><dt class="text-xs text-ink-muted">Di gudang</dt><dd class="text-lg font-bold">{{ kg(58500) }}</dd></div>
                <div><dt class="text-xs text-ink-muted">Dialokasikan</dt><dd class="text-lg font-bold">{{ kg(16000) }}</dd></div>
            </dl>
        </x-stat>
        <x-stat label="Total sisa tagihan" :value="rupiah(64250000)" hint="Dari 4 pesanan" />
    </section>

    <x-card title="Tombol">
        <div class="flex flex-wrap gap-2">
            <x-button variant="secondary">Sekunder</x-button>
            <x-button variant="ghost" icon="square-pen">Ubah</x-button>
            <x-button variant="danger" icon="trash-2">Hapus</x-button>
            <x-button disabled>Nonaktif</x-button>
            <x-button href="#tabel" variant="ghost">Tautan</x-button>
        </div>
        <p class="mt-3 text-ink-muted">Tombol utama (lime) hanya satu per halaman: lihat bagian atas.</p>
    </x-card>

    <x-card title="Notifikasi">
        <div class="flex flex-wrap items-center gap-3">
            <x-notification-bell />
            <p class="text-ink-muted">Lonceng notifikasi: jumlah yang belum dibaca tampil di sudut ikon. Di ponsel ada di bilah atas, di desktop di samping logo.</p>
        </div>
    </x-card>

    <x-card title="Status">
        <div class="flex flex-wrap gap-2">
            <x-chip chip="neutral">Menunggu penawaran</x-chip>
            <x-chip chip="attention">Perlu respons Anda</x-chip>
            <x-chip chip="success">Disetujui</x-chip>
            <x-chip chip="active">Dalam pengiriman</x-chip>
            <x-chip chip="success">Selesai</x-chip>
            <x-chip chip="danger">Dibatalkan</x-chip>
            <x-chip :status="App\Enums\Role::Admin" />
            <x-chip :status="App\Enums\Role::Pembeli" />
        </div>
    </x-card>

    <x-card title="Formulir">
        <form class="grid gap-4 md:grid-cols-2" onsubmit="return false">
            <x-input name="demo_name" label="Nama pelanggan" placeholder="Toko Contoh A" required />
            <x-input name="demo_qty" label="Jumlah" type="number" suffix="kg" help="Dalam kilogram, mis. 8000." />
            <x-select name="demo_regency" label="Kabupaten tujuan" placeholder="Pilih kabupaten" :options="['bangli' => 'Bangli', 'karangasem' => 'Karangasem', 'tabanan' => 'Tabanan']" />
            <x-input name="demo_date" label="Tanggal kirim" type="date" />
            <x-checkbox name="demo_active" label="Aktif" help="Hanya kendaraan aktif yang bisa dijadwalkan." checked />
            <x-checkbox name="demo_terms" label="Saya sudah memeriksa jumlahnya" :unchecked="false" />
            <x-textarea name="demo_notes" label="Catatan" class="md:col-span-2" placeholder="mis. bongkar di gudang belakang" />
            @php($errors->put('default', new Illuminate\Support\MessageBag(['demo_error' => 'Plat nomor sudah dipakai kendaraan lain.'])))
            <x-input name="demo_error" label="Plat nomor (contoh galat)" value="DR 0000 XX" />
        </form>
    </x-card>

    <x-card id="tabel" title="Pesanan terbaru" :padding="false">
        <x-slot:actions><x-button variant="ghost" href="#">Lihat semua</x-button></x-slot:actions>
        <x-data-table :headers="['Pesanan', 'Pelanggan', 'Tujuan', ['label' => 'Jumlah', 'align' => 'right'], 'Status', 'Bayar']">
            <tr><td class="font-bold">ORD-2612-0014</td><td>Toko Contoh A</td><td>Bangli</td><td class="text-right">{{ kg(8000) }}</td><td><x-chip chip="neutral">Menunggu penawaran</x-chip></td><td>—</td></tr>
            <tr><td class="font-bold">ORD-2612-0013</td><td>Peternakan Contoh B</td><td>Tabanan</td><td class="text-right">{{ kg(10000) }}</td><td><x-chip chip="neutral">Ditawarkan</x-chip></td><td>—</td></tr>
            <tr><td class="font-bold">ORD-2612-0011</td><td>UD Contoh C</td><td>Karangasem</td><td class="text-right">{{ kg(6000) }}</td><td><x-chip chip="active">Dalam pengiriman</x-chip></td><td><x-chip chip="neutral">Sebagian</x-chip></td></tr>
            <tr><td class="font-bold">ORD-2612-0009</td><td>Toko Contoh A</td><td>Bangli</td><td class="text-right">{{ kg(7500) }}</td><td><x-chip chip="success">Selesai</x-chip></td><td><x-chip chip="success">Lunas</x-chip></td></tr>
        </x-data-table>
    </x-card>

    <x-card title="Status pengiriman KRM-2612-0007">
        <x-timeline :steps="[
            ['label' => 'Dijadwalkan', 'time' => waktu('2026-12-04 16:10:00'), 'state' => 'done'],
            ['label' => 'Dalam pengiriman', 'time' => waktu('2026-12-05 06:30:00'), 'meta' => 'DR 0000 XX', 'state' => 'current'],
            ['label' => 'Selesai', 'state' => 'upcoming'],
        ]" />
    </x-card>

    <section class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <x-card title="Kosong">
            <x-empty-state icon="truck" title="Belum ada pengiriman">
                Jadwalkan pengiriman dari pesanan yang sudah disetujui.
                <x-slot:action><x-button href="#">Lihat pesanan</x-button></x-slot:action>
            </x-empty-state>
        </x-card>

        <x-card title="Dialog konfirmasi">
            <p class="text-ink-muted">Dipakai untuk menolak penawaran, membatalkan pesanan, dan mengubah status pengiriman.</p>
            <div class="mt-4" x-data>
                <x-button type="button" variant="danger" x-on:click="$dispatch('open-modal', 'demo-confirm')">Batalkan pesanan</x-button>
            </div>
        </x-card>
    </section>

    <x-modal name="demo-confirm" title="Batalkan pesanan ORD-2612-0014?" max-width="md" focusable>
        Alokasi stok untuk pesanan ini akan dilepas. Tindakan ini tidak bisa dibatalkan.
        <x-slot:footer>
            <x-button type="button" x-on:click="$dispatch('close')">Kembali</x-button>
            <x-button type="button" variant="danger" x-on:click="$dispatch('close')">Ya, batalkan</x-button>
        </x-slot:footer>
    </x-modal>
</x-app-layout>
