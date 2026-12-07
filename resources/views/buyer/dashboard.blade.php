{{--
    Buyer dashboard, in the DESIGN §4 order: 1) offers waiting for the
    buyer's response, 2) active deliveries with a timeline, 3) remaining
    balance and the bank accounts, 4) "Buat pesanan". Only this buyer's
    data (ReportService::buyerDashboard). Accepting or rejecting happens on
    the order page, where the offer card has its confirm dialogs; this page
    links there, so "Buat pesanan" stays the one primary button.
--}}
@php
    $buyer = App\Enums\Role::Pembeli;
    $paymentService = app(App\Services\PaymentService::class);
@endphp

<x-app-layout title="Dasbor">
    <x-page-head title="Dasbor" :help="'Halo, '.auth()->user()->name.'. Penawaran, pengiriman, dan tagihan Anda.'" />

    <section aria-labelledby="offers-title" class="space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <h2 id="offers-title" class="text-lg font-bold">Penawaran menunggu respons Anda</h2>
            @if ($offers->isNotEmpty())
                <x-chip chip="attention">{{ $offers->count() }}</x-chip>
            @endif
        </div>

        @if ($offers->isEmpty())
            <x-card>
                <p class="text-ink-muted">Tidak ada penawaran yang menunggu respons Anda. Penawaran harga dari admin akan muncul di sini.</p>
                <x-button variant="ghost" :href="route('buyer.orders.index')" icon="clipboard-list" class="mt-3 -ml-3">Lihat pesanan saya</x-button>
            </x-card>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($offers as $order)
                    @php
                        $offer = $order->openOffer;
                        $expired = $offer->isPastValidity();
                    @endphp
                    <article class="card space-y-4 border-maize/60" aria-label="Penawaran untuk {{ $order->code }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-bold">{{ $order->code }}</p>
                            @if ($expired)
                                <x-chip label="Kedaluwarsa" chip="neutral" />
                            @else
                                <x-chip :status="$order->status" :for="$buyer" :label="$order->status->labelFor($buyer)" />
                            @endif
                        </div>
                        <dl class="space-y-2 tabular">
                            <div class="flex justify-between gap-4"><dt class="text-ink-muted">Jumlah</dt><dd class="font-bold">{{ kg($order->qty_kg) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-muted">Harga / kg</dt><dd class="font-bold">{{ rupiah($offer->price_per_kg) }}</dd></div>
                            <div class="flex justify-between gap-4 border-t border-line pt-2"><dt class="font-bold">Total</dt><dd class="text-lg font-bold">{{ rupiah($offer->total_amount) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-muted">Berlaku hingga</dt><dd>{{ tanggal($offer->valid_until) }}</dd></div>
                        </dl>
                        <x-button icon="arrow-right" class="w-full" :href="route('buyer.orders.show', $order)">
                            {{ $expired ? 'Lihat pesanan' : 'Setujui atau tolak' }}
                        </x-button>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    <section aria-labelledby="deliveries-title" class="space-y-3">
        <h2 id="deliveries-title" class="text-lg font-bold">Pengiriman aktif</h2>

        @if ($deliveries->isEmpty())
            <x-card>
                <p class="text-ink-muted">Belum ada pengiriman yang berjalan. Setelah pesanan dijadwalkan, posisinya tampil di sini.</p>
                <x-button variant="ghost" :href="route('buyer.orders.index')" icon="clipboard-list" class="mt-3 -ml-3">Lihat pesanan saya</x-button>
            </x-card>
        @else
            @foreach ($deliveries as $shipment)
                <x-card>
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-bold">{{ $shipment->code }}</p>
                            <p class="text-[13px] text-ink-muted">
                                Pesanan <a href="{{ route('buyer.orders.show', $shipment->order) }}" class="font-bold text-primary hover:underline">{{ $shipment->order->code }}</a>
                                · {{ kg($shipment->order->qty_kg) }} ke {{ $shipment->order->destination_regency }}
                            </p>
                        </div>
                        <x-chip :status="$shipment->status" />
                    </div>

                    <x-timeline :steps="App\Support\ShipmentTimeline::steps($shipment)" />

                    <dl class="mt-4 grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-[13px] text-ink-muted">Kendaraan</dt>
                            <dd class="font-bold tabular">{{ $shipment->vehicle->plate_number }} <span class="font-normal text-ink-muted">· {{ $shipment->vehicle->type }}</span></dd>
                        </div>
                        <div>
                            <dt class="text-[13px] text-ink-muted">Pengemudi</dt>
                            <dd class="font-bold">{{ $shipment->driver->name }} · <a href="tel:{{ $shipment->driver->phone }}" class="font-normal tabular text-primary hover:underline">{{ $shipment->driver->phone }}</a></dd>
                        </div>
                    </dl>
                </x-card>
            @endforeach
        @endif
    </section>

    <section class="grid grid-cols-1 gap-4 lg:grid-cols-3" aria-label="Tagihan dan pesanan baru">
        <x-card title="Sisa tagihan" class="lg:col-span-2">
            <p @class(['text-[32px] font-bold leading-tight tabular', 'text-warning' => $receivables->isNotEmpty()])>{{ rupiah($outstanding) }}</p>

            @if ($receivables->isEmpty())
                <p class="mt-1 text-ink-muted">Tidak ada tagihan yang belum lunas.</p>
            @else
                <ul class="mt-3 divide-y divide-line border-t border-line">
                    @foreach ($receivables as $order)
                        @php
                            $summary = $paymentService->summary($order);
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                            <a href="{{ route('buyer.orders.show', $order) }}" class="font-bold text-primary hover:underline">{{ $order->code }}</a>
                            <span class="flex items-center gap-3">
                                <span class="font-bold tabular whitespace-nowrap">{{ rupiah($summary['balance']) }}</span>
                                <x-chip :status="$summary['status']" />
                            </span>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-4 rounded-md border border-line bg-surface-muted px-4 py-3">
                    <p class="font-bold">Transfer ke rekening</p>
                    @if ($bank_accounts)
                        <ul class="mt-2 space-y-2">
                            @foreach ($bank_accounts as $account)
                                <li>
                                    <span class="font-bold">{{ $account['bank'] }}</span>
                                    <span class="tabular">{{ $account['account_number'] }}</span>
                                    <span class="text-ink-muted">a.n. {{ $account['account_name'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-[13px] text-ink-muted">Cantumkan kode pesanan di berita transfer. Admin mencatat pembayaran setelah dana masuk.</p>
                    @else
                        <p class="mt-1 text-ink-muted">Rekening belum diatur. Hubungi admin untuk cara pembayaran.</p>
                    @endif
                </div>
            @endif
        </x-card>

        <x-card title="Butuh jagung lagi?">
            <p class="text-ink-muted">Pesan jumlah yang Anda perlukan. Admin akan mengirim penawaran harga.</p>
            <div class="mt-4 flex flex-col gap-2">
                <x-button variant="primary" icon="plus" :href="route('buyer.orders.create')">Buat pesanan</x-button>
                <x-button variant="ghost" icon="package" :href="route('buyer.stock.index')">Lihat stok tersedia</x-button>
            </div>
        </x-card>
    </section>
</x-app-layout>
