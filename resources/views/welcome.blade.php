{{--
    T6.2 Landing page (PLAN §5): who UD Prasetya is, "Cara memesan" in 4 steps, and Masuk / Daftar.
    Guests only: the `/` route sends a signed-in user to their own dashboard (homeUrl()).
    No prices (R5: each order gets its own offer), no testimonials, no photos of people.

    Layout: headline + corn photo, the Sumbawa → Bali route
    (the signature: it draws itself as it scrolls into view), the four steps with the chip the
    buyer sees at each one, what stays on record, then the questions new buyers ask. Photos: Wikimedia Commons, CC BY-SA 4.0,
    credited in the footer.
--}}
@use('App\Enums\OrderStatus')
@use('App\Enums\PaymentStatus')
@use('App\Enums\Role')
@use('App\Enums\ShipmentStatus')
@php
    $business = App\Support\Settings::businessProfile();
    $regencies = App\Support\Settings::regencies();
    $regencyList = count($regencies) > 1
        ? implode(', ', array_slice($regencies, 0, -1)).(count($regencies) > 2 ? ',' : '').' dan '.last($regencies)
        : implode('', $regencies);

    // Each step lists the order status chip(s) the buyer sees at that point, straight from the enum.
    $steps = [
        ['title' => 'Daftar dan kirim pesanan', 'text' => 'Buat akun pembeli, lalu isi jumlah jagung (kg), kabupaten tujuan, dan alamat pengiriman.', 'statuses' => [OrderStatus::MenungguPenawaran]],
        ['title' => 'Terima penawaran harga', 'text' => 'Admin mengirim harga per kg untuk pesanan Anda, sesuai harga pasar hari itu.', 'statuses' => [OrderStatus::Ditawarkan]],
        ['title' => 'Setujui atau tolak', 'text' => 'Jagung disiapkan untuk Anda setelah penawaran disetujui. Jika ditolak, admin bisa mengirim penawaran baru.', 'statuses' => [OrderStatus::Disetujui, OrderStatus::DitolakPembeli]],
        ['title' => 'Pantau pengiriman', 'text' => 'Lihat jadwal, kendaraan, dan pengemudi sampai jagung tiba, lalu transfer pembayaran ke rekening usaha.', 'statuses' => [OrderStatus::DalamPengiriman, OrderStatus::Selesai]],
    ];

    $records = [
        ['title' => 'Status pesanan', 'text' => 'Lihat apakah pesanan menunggu penawaran, perlu respons Anda, atau sudah diproses.', 'chips' => collect([OrderStatus::MenungguPenawaran, OrderStatus::Ditawarkan, OrderStatus::Dijadwalkan])->map(fn ($s) => [$s->labelFor(Role::Pembeli), $s->chipFor(Role::Pembeli)])],
        ['title' => 'Jadwal pengiriman', 'text' => 'Tanggal kirim, nomor polisi kendaraan, dan pengemudi untuk setiap pengiriman.', 'chips' => collect(ShipmentStatus::cases())->map(fn ($s) => [$s->label(), $s->chip()])],
        ['title' => 'Sisa tagihan', 'text' => 'Setiap transfer yang dicatat admin dan sisa tagihan per pesanan, beserta rekening tujuan.', 'chips' => collect(PaymentStatus::cases())->map(fn ($s) => [$s->label(), $s->chip()])],
    ];

    $display = 'font-bold tracking-[-0.035em] text-balance';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head', ['title' => null])
        <meta name="description" content="{{ $business['name'] }} menjual dan mengirim jagung pipilan kering dari Sumbawa ke pembeli di Bali. Pesan, terima penawaran harga, dan pantau pengiriman secara online.">
        <link rel="preload" as="image" href="{{ asset('images/landing/kernels-1920.webp') }}" imagesrcset="{{ asset('images/landing/kernels-960.webp') }} 960w, {{ asset('images/landing/kernels-1920.webp') }} 1920w" imagesizes="(min-width: 1440px) 1376px, 100vw" fetchpriority="high">
        <style>
            /* Route legs: land is a solid line, sea is a wave. The wave is a mask so its colour stays a token. */
            .route-line { position: absolute; background: var(--color-primary); }
            .route-sea .route-line {
                background: var(--color-ink-muted);
                -webkit-mask: var(--wave) repeat; mask: var(--wave) repeat;
            }
            .route-line { left: 11px; top: 0; bottom: 0; width: 2px; }
            .route-sea .route-line { left: 6px; width: 12px; --wave: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='16'%3E%3Cpath d='M6 0q-5 4 0 8t0 8' fill='none' stroke='black' stroke-width='2'/%3E%3C/svg%3E"); }
            @media (min-width: 1024px) {
                .route-line { left: 0; right: 0; top: 11px; bottom: auto; width: auto; height: 2px; }
                .route-sea .route-line { left: 0; top: 6px; width: auto; height: 12px; --wave: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='12'%3E%3Cpath d='M0 6q4-5 8 0t8 0' fill='none' stroke='black' stroke-width='2'/%3E%3C/svg%3E"); }
            }

            /* The one authored motion: each leg draws in turn as the route scrolls into view. */
            @media (prefers-reduced-motion: no-preference) {
                @supports (animation-timeline: view()) {
                    .route { view-timeline: --route block; }
                    .route-line { animation: route-draw-y linear both; animation-timeline: --route; }
                    /* Finished by the time the route is fully on screen, so it never rests half drawn. */
                    .route > :nth-child(1) .route-line { animation-range: entry 0% entry 30%; }
                    .route > :nth-child(2) .route-line { animation-range: entry 30% entry 55%; }
                    .route > :nth-child(3) .route-line { animation-range: entry 55% entry 80%; }
                    .route > :nth-child(4) .route-line { animation-range: entry 80% entry 100%; }
                    @media (min-width: 1024px) {
                        .route-line { animation-name: route-draw-x; }
                    }
                }
            }
            @keyframes route-draw-y { from { clip-path: inset(0 0 100% 0); } to { clip-path: inset(0); } }
            @keyframes route-draw-x { from { clip-path: inset(0 100% 0 0); } to { clip-path: inset(0); } }
        </style>
    </head>
    <body class="min-h-screen">
        <a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:font-bold">Langsung ke isi</a>

        <header>
            <div class="mx-auto flex max-w-[1440px] items-center justify-between gap-4 px-4 py-5 sm:px-6 lg:px-8">
                <x-brand href="{{ route('home') }}" />
                <nav aria-label="Halaman" class="flex items-center gap-1 sm:gap-2">
                    <a href="#cara-memesan" class="hidden rounded-full px-3 py-2 text-sm font-bold text-ink-muted transition-colors hover:text-ink sm:inline-flex">Cara memesan</a>
                    <x-button variant="ghost" :href="route('login')">Masuk</x-button>
                </nav>
            </div>
        </header>

        <main id="isi">
            @if (session()->hasAny(['success', 'error', 'warning', 'info']))
                <div class="mx-auto max-w-[1440px] px-4 pb-2 sm:px-6 lg:px-8"><x-flash /></div>
            @endif

            {{-- Intro: the headline, then the product itself --}}
            <section aria-labelledby="judul" class="mx-auto max-w-[1440px] px-4 pt-8 pb-20 sm:px-6 lg:px-8 lg:pt-14 lg:pb-28">
                {{-- One left edge for headline, lead and photo; the buttons close the row on the right. --}}
                <h1 id="judul" class="{{ $display }} max-w-[20ch] text-[clamp(2.5rem,6vw,5.5rem)] leading-[0.98]">
                    Jagung pipilan kering dari Sumbawa, diantar ke usaha Anda di Bali.
                </h1>
                <div class="mt-8 flex flex-col gap-6 lg:mt-10 lg:flex-row lg:items-end lg:justify-between lg:gap-16">
                    <p class="max-w-[60ch] text-base leading-relaxed text-ink-muted lg:text-[17px]">
                        {{ $business['name'] }} membeli jagung pipilan kering dari petani di Sumbawa, lalu menjual dan mengantarnya dengan armada sendiri
                        ke pembeli di Kabupaten {{ $regencyList }}. Pesanan, penawaran harga, pengiriman, dan pembayaran Anda tercatat di satu tempat.
                    </p>
                    <div class="flex shrink-0 flex-wrap gap-3">
                        <x-button variant="primary" icon="user-plus" :href="route('register')">Daftar sebagai pembeli</x-button>
                        <x-button :href="route('login')">Sudah punya akun? Masuk</x-button>
                    </div>
                </div>

                <img
                    src="{{ asset('images/landing/kernels-1920.webp') }}"
                    srcset="{{ asset('images/landing/kernels-960.webp') }} 960w, {{ asset('images/landing/kernels-1920.webp') }} 1920w"
                    sizes="(min-width: 1440px) 1376px, 100vw"
                    width="1920" height="1280"
                    fetchpriority="high"
                    alt="Jagung pipilan kering dijemur di atas lantai semen"
                    class="mt-10 aspect-[4/3] w-full rounded-xl object-cover object-[30%_50%] sm:aspect-[16/9] lg:mt-14 xl:aspect-[21/9]"
                >

                {{-- Signature: the route the corn travels, laid over the bottom of the photo --}}
                <div class="relative mx-3 -mt-20 rounded-xl bg-surface p-6 shadow-overlay sm:mx-6 sm:-mt-28 sm:p-8 lg:mx-10 lg:p-10" aria-labelledby="rute">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between lg:gap-12">
                        <h2 id="rute" class="max-w-[30ch] text-xl font-bold tracking-tight text-balance lg:text-[26px] lg:leading-tight">
                            Dari Sumbawa, menyeberang dua selat, sampai ke tempat Anda.
                        </h2>
                        <p class="max-w-[52ch] text-ink-muted lg:text-right">
                            Diantar dengan kendaraan dan pengemudi {{ $business['name'] }} sendiri. Tanggal kirim, nomor polisi, dan nama pengemudi muncul di akun Anda.
                        </p>
                    </div>

                    <ol class="route mt-8 grid grid-cols-1 lg:mt-12 lg:grid-cols-[1fr_1fr_1fr_1fr_minmax(13rem,auto)]" aria-label="Rute pengiriman jagung">
                        <li class="route-land relative pb-10 pl-12 lg:pt-12 lg:pr-6 lg:pb-0 lg:pl-0">
                            <span class="route-line" aria-hidden="true"></span>
                            <span class="absolute top-0 left-0 size-6 rounded-full border-2 border-primary bg-surface" aria-hidden="true"></span>
                            <p class="text-2xl font-bold tracking-tight">Sumbawa</p>
                            <p class="mt-1 text-ink-muted">{{ $business['address'] }}</p>
                        </li>
                        <li class="route-sea relative pb-10 pl-12 lg:pt-12 lg:pr-6 lg:pb-0 lg:pl-0">
                            <span class="route-line" aria-hidden="true"></span>
                            <p class="flex items-center gap-2 text-2xl font-bold tracking-tight"><x-lucide-ship class="size-5 text-ink-muted" aria-hidden="true" />Selat Alas</p>
                            <p class="mt-1 text-ink-muted">Kapal penyeberangan</p>
                        </li>
                        <li class="route-land relative pb-10 pl-12 lg:pt-12 lg:pr-6 lg:pb-0 lg:pl-0">
                            <span class="route-line" aria-hidden="true"></span>
                            <p class="flex items-center gap-2 text-2xl font-bold tracking-tight"><x-lucide-truck class="size-5 text-primary" aria-hidden="true" />Lombok</p>
                            <p class="mt-1 text-ink-muted">Jalan darat</p>
                        </li>
                        <li class="route-sea relative pb-10 pl-12 lg:pt-12 lg:pr-6 lg:pb-0 lg:pl-0">
                            <span class="route-line" aria-hidden="true"></span>
                            <p class="flex items-center gap-2 text-2xl font-bold tracking-tight"><x-lucide-ship class="size-5 text-ink-muted" aria-hidden="true" />Selat Lombok</p>
                            <p class="mt-1 text-ink-muted">Kapal penyeberangan</p>
                        </li>
                        <li class="relative pl-12 lg:pt-12 lg:pl-0">
                            <span class="absolute top-0 left-0 size-6 rounded-full border-2 border-ink bg-accent" aria-hidden="true"></span>
                            <p class="text-2xl font-bold tracking-tight">Bali</p>
                            <ul class="mt-2 flex flex-wrap gap-2" aria-label="Kabupaten tujuan">
                                @foreach ($regencies as $regency)
                                    <li class="inline-flex items-center gap-1.5 rounded-full border border-line-strong bg-surface px-3 py-1 text-[13px] font-bold">
                                        <x-lucide-map-pin class="size-3.5 text-primary" aria-hidden="true" />{{ $regency }}
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    </ol>
                </div>
            </section>

            {{-- Cara memesan: a real sequence, so it is numbered --}}
            <section class="border-y border-line bg-surface" aria-labelledby="cara-memesan">
                <div class="mx-auto grid max-w-[1440px] grid-cols-1 gap-10 px-4 py-20 sm:px-6 lg:grid-cols-12 lg:px-8 lg:py-28">
                    <div class="lg:col-span-4">
                        <div class="lg:sticky lg:top-10">
                            <h2 id="cara-memesan" class="{{ $display }} scroll-mt-8 text-[clamp(2rem,3.8vw,3.25rem)] leading-[1.05]">Cara memesan</h2>
                            <p class="mt-3 text-base text-ink-muted">Empat langkah, dari pesanan sampai jagung tiba di tempat Anda.</p>
                            <p class="mt-8 max-w-[40ch] border-t border-line pt-5 text-ink-muted">
                                Harga tidak dipasang di halaman ini. Setiap pesanan mendapat penawaran sendiri, mengikuti harga pasar pada hari itu.
                            </p>
                        </div>
                    </div>

                    <ol class="lg:col-span-8">
                        @foreach ($steps as $i => $step)
                            <li class="relative grid grid-cols-[3rem_1fr] gap-x-4 gap-y-3 pb-12 last:pb-0 sm:grid-cols-[4.5rem_1fr] sm:gap-x-6">
                                @unless ($loop->last)
                                    <span class="absolute top-16 bottom-3 left-[1.4rem] w-px bg-line-strong sm:left-[2.15rem]" aria-hidden="true"></span>
                                @endunless
                                <span class="text-[clamp(2.75rem,5vw,4rem)] leading-none font-bold tracking-[-0.04em] text-primary tabular" aria-hidden="true">{{ $i + 1 }}</span>
                                <div class="border-t border-line pt-4">
                                    <h3 class="text-xl font-bold tracking-tight"><span class="sr-only">Langkah {{ $i + 1 }}: </span>{{ $step['title'] }}</h3>
                                    <p class="mt-2 max-w-[56ch] text-base leading-relaxed text-ink-muted">{{ $step['text'] }}</p>
                                    <p class="mt-4 flex flex-wrap items-center gap-2 text-[13px] text-ink-muted">
                                        <span>Status di akun Anda:</span>
                                        @foreach ($step['statuses'] as $status)
                                            <span class="{{ $status->chipFor(Role::Pembeli) }}">{{ $status->labelFor(Role::Pembeli) }}</span>
                                        @endforeach
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            {{-- What stays on record --}}
            <section class="mx-auto grid max-w-[1440px] grid-cols-1 items-center gap-10 px-4 py-20 sm:px-6 lg:grid-cols-12 lg:gap-16 lg:px-8 lg:py-28" aria-labelledby="tercatat">
                <img
                    src="{{ asset('images/landing/sacks-1440.webp') }}"
                    srcset="{{ asset('images/landing/sacks-720.webp') }} 720w, {{ asset('images/landing/sacks-1440.webp') }} 1440w"
                    sizes="(min-width: 1024px) 40vw, 100vw"
                    width="1440" height="958"
                    loading="lazy" decoding="async"
                    alt="Karung jagung bertumpuk di gudang"
                    class="aspect-[4/3] w-full rounded-xl object-cover lg:col-span-5 lg:aspect-[4/5]"
                >
                <div class="lg:col-span-7">
                    <h2 id="tercatat" class="{{ $display }} text-[clamp(2rem,3.8vw,3.25rem)] leading-[1.05]">Semua tercatat, tidak lagi di buku catatan</h2>
                    <dl class="mt-10">
                        @foreach ($records as $record)
                            <div class="grid grid-cols-1 gap-2 border-t border-line py-6 sm:grid-cols-[11rem_1fr] sm:gap-6">
                                <dt class="text-base font-bold">{{ $record['title'] }}</dt>
                                <dd>
                                    <p class="max-w-[56ch] text-base leading-relaxed text-ink-muted">{{ $record['text'] }}</p>
                                    <p class="mt-3 flex flex-wrap gap-2">
                                        @foreach ($record['chips'] as [$label, $chip])
                                            <span class="{{ $chip }}">{{ $label }}</span>
                                        @endforeach
                                    </p>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </section>

            {{-- The questions a buyer asks before the first order --}}
            <section class="border-t border-line bg-surface" aria-labelledby="pertanyaan">
                <div class="mx-auto grid max-w-[1440px] grid-cols-1 gap-10 px-4 py-20 sm:px-6 lg:grid-cols-12 lg:px-8 lg:py-28">
                    <div class="lg:col-span-4">
                        <h2 id="pertanyaan" class="{{ $display }} text-[clamp(2rem,3.8vw,3.25rem)] leading-[1.05]">Sebelum Anda memesan</h2>
                        <p class="mt-3 text-base text-ink-muted">Yang biasa ditanyakan pembeli baru ke {{ $business['name'] }}.</p>
                    </div>
                    <dl class="grid grid-cols-1 gap-x-12 gap-y-10 sm:grid-cols-2 lg:col-span-8">
                        @foreach ([
                            ['tag', 'Berapa harganya?', 'Ditawarkan per pesanan, sesuai harga pasar hari itu. Anda bebas menyetujui atau menolak.'],
                            ['truck', 'Dikirim ke mana?', 'Kab. '.$regencyList.', dengan kendaraan dan pengemudi kami sendiri.'],
                            ['wallet', 'Bagaimana membayarnya?', 'Transfer bank, boleh bertahap. Sisa tagihan selalu terlihat di akun Anda.'],
                            ['wheat', 'Dari mana jagungnya?', 'Jagung pipilan kering dari petani Sumbawa, dikumpulkan di '.$business['address'].'.'],
                        ] as [$icon, $question, $answer])
                            <div class="border-t border-line pt-5">
                                <dt class="flex items-center gap-3 text-lg font-bold tracking-tight">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-primary-soft text-primary" aria-hidden="true">
                                        <x-dynamic-component :component="'lucide-'.$icon" class="size-[18px]" />
                                    </span>
                                    {{ $question }}
                                </dt>
                                <dd class="mt-3 max-w-[48ch] text-base leading-relaxed text-ink-muted">{{ $answer }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </section>

            {{-- Close: one more way in, without a second lime button --}}
            <section class="mx-auto max-w-[1440px] px-4 py-20 sm:px-6 lg:px-8 lg:py-28" aria-labelledby="mulai">
                <div class="flex flex-col gap-6 border-t-2 border-ink pt-10 lg:flex-row lg:items-end lg:justify-between">
                    <h2 id="mulai" class="{{ $display }} max-w-[22ch] text-[clamp(1.75rem,3vw,2.5rem)] leading-[1.1]">Buat akun pembeli, lalu kirim pesanan pertama Anda.</h2>
                    <div class="flex flex-wrap gap-3">
                        <x-button icon="user-plus" :href="route('register')">Daftar sebagai pembeli</x-button>
                        <x-button variant="ghost" :href="route('login')">Masuk</x-button>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-line">
            <div class="mx-auto flex max-w-[1440px] flex-col gap-2 px-4 py-6 text-[13px] text-ink-muted sm:px-6 lg:flex-row lg:items-center lg:justify-between lg:px-8">
                <p>{{ $business['name'] }} · {{ $business['address'] }}@if ($business['phone']) · Telp. {{ $business['phone'] }}@endif</p>
                <p>
                    Foto: <a class="underline underline-offset-2 hover:text-ink" href="https://commons.wikimedia.org/wiki/File:Drying_corn_kernels.jpg">Benlisquare</a>,
                    <a class="underline underline-offset-2 hover:text-ink" href="https://commons.wikimedia.org/wiki/File:Maize_sacks.jpg">Cut angles</a>
                    (<a class="underline underline-offset-2 hover:text-ink" href="https://creativecommons.org/licenses/by-sa/4.0/deed.id">CC BY-SA 4.0</a>), Wikimedia Commons
                </p>
            </div>
        </footer>
    </body>
</html>
