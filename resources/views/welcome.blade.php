{{--
    T6.2 Landing page (PLAN §5): who UD Prasetya is, "Cara memesan" in 4 steps, and Masuk / Daftar.
    Guests only: the `/` route sends a signed-in user to their own dashboard (homeUrl()).
    No prices (R5: each order gets its own offer), no testimonials, no photos of people.
--}}
@php
    $business = App\Support\Settings::businessProfile();
    $regencies = App\Support\Settings::regencies();
    $regencyList = count($regencies) > 1
        ? implode(', ', array_slice($regencies, 0, -1)).(count($regencies) > 2 ? ',' : '').' dan '.last($regencies)
        : implode('', $regencies);

    $steps = [
        ['icon' => 'user-plus', 'title' => 'Daftar dan kirim pesanan', 'text' => 'Buat akun pembeli, lalu isi jumlah jagung (kg), kabupaten tujuan, dan alamat pengiriman.'],
        ['icon' => 'receipt-text', 'title' => 'Terima penawaran harga', 'text' => 'Admin mengirim harga per kg untuk pesanan Anda, sesuai harga pasar hari itu.'],
        ['icon' => 'circle-check', 'title' => 'Setujui atau tolak', 'text' => 'Jagung disiapkan untuk Anda setelah penawaran disetujui. Jika ditolak, admin bisa mengirim penawaran baru.'],
        ['icon' => 'truck', 'title' => 'Pantau pengiriman', 'text' => 'Lihat jadwal, kendaraan, dan pengemudi sampai jagung tiba, lalu transfer pembayaran ke rekening usaha.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head', ['title' => null])
        <meta name="description" content="{{ $business['name'] }} menjual dan mengirim jagung pipilan kering dari Sumbawa ke pembeli di Bali. Pesan, terima penawaran harga, dan pantau pengiriman secara online.">
    </head>
    <body class="min-h-screen">
        <a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:font-bold">Langsung ke isi</a>

        <header class="border-b border-line bg-surface">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
                <x-brand href="{{ route('home') }}" />
                <nav aria-label="Akun" class="flex items-center gap-2">
                    <x-button variant="ghost" :href="route('login')">Masuk</x-button>
                </nav>
            </div>
        </header>

        <main id="isi">
            @if (session()->hasAny(['success', 'error', 'warning', 'info']))
                <div class="mx-auto max-w-6xl px-4 pt-6 sm:px-6"><x-flash /></div>
            @endif
            {{-- Intro --}}
            <section class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-8 px-4 py-12 sm:px-6 lg:grid-cols-5 lg:py-20">
                <div class="lg:col-span-3">
                    <p class="chip-success mb-4">Jagung pipilan kering · Sumbawa ke Bali</p>
                    <h1 class="text-[32px] leading-tight font-bold tracking-tight sm:text-[40px]">Pesan jagung untuk usaha Anda, tanpa bolak-balik telepon.</h1>
                    <p class="mt-4 max-w-2xl text-base text-ink-muted">
                        {{ $business['name'] }} membeli jagung pipilan kering dari petani di Sumbawa, lalu menjual dan mengantarnya dengan armada sendiri
                        ke pembeli di Kabupaten {{ $regencyList }}. Pesanan, penawaran harga, pengiriman, dan pembayaran Anda tercatat di satu tempat.
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <x-button variant="primary" icon="user-plus" :href="route('register')">Daftar sebagai pembeli</x-button>
                        <x-button :href="route('login')">Sudah punya akun? Masuk</x-button>
                    </div>
                </div>

                <x-card class="lg:col-span-2" aria-labelledby="sekilas">
                    <h2 id="sekilas" class="text-lg font-bold">Sekilas {{ $business['name'] }}</h2>
                    <dl class="mt-4 divide-y divide-line">
                        <div class="flex flex-col gap-0.5 py-3 sm:flex-row sm:justify-between sm:gap-4">
                            <dt class="text-[13px] text-ink-muted">Produk</dt>
                            <dd class="font-bold sm:text-right">Jagung pipilan kering</dd>
                        </div>
                        <div class="flex flex-col gap-0.5 py-3 sm:flex-row sm:justify-between sm:gap-4">
                            <dt class="text-[13px] text-ink-muted">Asal</dt>
                            <dd class="font-bold sm:text-right">{{ $business['address'] }}</dd>
                        </div>
                        <div class="flex flex-col gap-0.5 py-3 sm:flex-row sm:justify-between sm:gap-4">
                            <dt class="text-[13px] text-ink-muted">Tujuan pengiriman</dt>
                            <dd class="font-bold sm:text-right">Kab. {{ $regencyList }}</dd>
                        </div>
                        <div class="flex flex-col gap-0.5 py-3 sm:flex-row sm:justify-between sm:gap-4">
                            <dt class="text-[13px] text-ink-muted">Pengiriman</dt>
                            <dd class="font-bold sm:text-right">Kendaraan dan pengemudi sendiri</dd>
                        </div>
                        <div class="flex flex-col gap-0.5 py-3 sm:flex-row sm:justify-between sm:gap-4">
                            <dt class="text-[13px] text-ink-muted">Harga</dt>
                            <dd class="font-bold sm:text-right">Ditawarkan per pesanan</dd>
                        </div>
                        <div class="flex flex-col gap-0.5 py-3 sm:flex-row sm:justify-between sm:gap-4">
                            <dt class="text-[13px] text-ink-muted">Pembayaran</dt>
                            <dd class="font-bold sm:text-right">Transfer bank, boleh bertahap</dd>
                        </div>
                    </dl>
                </x-card>
            </section>

            {{-- Cara memesan --}}
            <section class="border-y border-line bg-surface" aria-labelledby="cara-memesan">
                <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:py-16">
                    <h2 id="cara-memesan" class="text-2xl font-bold tracking-tight">Cara memesan</h2>
                    <p class="mt-1 text-ink-muted">Empat langkah, dari pesanan sampai jagung tiba di tempat Anda.</p>

                    <ol class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($steps as $i => $step)
                            <li class="rounded-[14px] border border-line bg-canvas p-5">
                                <div class="flex items-center gap-3">
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-surface tabular" aria-hidden="true">{{ $i + 1 }}</span>
                                    <x-dynamic-component :component="'lucide-'.$step['icon']" class="size-5 text-primary" aria-hidden="true" />
                                </div>
                                <h3 class="mt-4 text-base font-bold"><span class="sr-only">Langkah {{ $i + 1 }}: </span>{{ $step['title'] }}</h3>
                                <p class="mt-1 text-ink-muted">{{ $step['text'] }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            {{-- What the buyer gets --}}
            <section class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:py-16" aria-labelledby="tercatat">
                <h2 id="tercatat" class="text-2xl font-bold tracking-tight">Semua tercatat, tidak lagi di buku catatan</h2>
                <ul class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-3">
                    <li class="card">
                        <x-lucide-clipboard-list class="size-5 text-primary" aria-hidden="true" />
                        <h3 class="mt-3 font-bold">Status pesanan</h3>
                        <p class="mt-1 text-ink-muted">Lihat apakah pesanan menunggu penawaran, perlu respons Anda, atau sudah diproses.</p>
                    </li>
                    <li class="card">
                        <x-lucide-calendar-clock class="size-5 text-primary" aria-hidden="true" />
                        <h3 class="mt-3 font-bold">Jadwal pengiriman</h3>
                        <p class="mt-1 text-ink-muted">Tanggal kirim, nomor polisi kendaraan, dan pengemudi, dengan status Dijadwalkan, Dalam pengiriman, dan Selesai.</p>
                    </li>
                    <li class="card">
                        <x-lucide-wallet class="size-5 text-primary" aria-hidden="true" />
                        <h3 class="mt-3 font-bold">Sisa tagihan</h3>
                        <p class="mt-1 text-ink-muted">Setiap transfer yang dicatat admin dan sisa tagihan per pesanan, beserta rekening tujuan.</p>
                    </li>
                </ul>
            </section>
        </main>

        <footer class="border-t border-line">
            <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-6 text-[13px] text-ink-muted sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p>{{ $business['name'] }} · {{ $business['address'] }}@if ($business['phone']) · Telp. {{ $business['phone'] }}@endif</p>
                <p>Sistem informasi distribusi jagung</p>
            </div>
        </footer>
    </body>
</html>
