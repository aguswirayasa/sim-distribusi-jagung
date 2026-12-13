{{--
    A-04 / A-05 admin order detail: order info with available stock beside the qty,
    the offer form (live total in Alpine), offer history, and cancel with a confirm modal.
--}}
@php
    $status = $order->status;
    $open = $order->openOffer;
    $short = bccomp((string) $order->qty_kg, (string) $available, 2) > 0;
    $canSchedule = $status === App\Enums\OrderStatus::Disetujui && Route::has('admin.shipments.create');
@endphp
<x-app-layout :title="'Pesanan '.$order->code">
    <x-page-head :title="$order->code" :help="'Dipesan '.waktu($order->created_at).($order->creator?->isAdmin() ? ' · dicatat oleh admin' : '')">
        <div class="flex flex-wrap items-center gap-2">
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.orders.index')" class="-ml-2.5">Pesanan</x-button>
            <x-chip :status="$status" />
        </div>
        @if ($canSchedule || $status->isCancellableByAdmin())
            <x-slot:actions>
                @if ($status->isCancellableByAdmin())
                    <x-button variant="danger" type="button" icon="circle-x" x-data x-on:click="$dispatch('open-modal', 'cancel-order')">
                        {{ $status->hasDealPrice() ? 'Batalkan pesanan' : 'Tolak pesanan' }}
                    </x-button>
                @endif
                @if ($canSchedule)
                    <x-button variant="primary" icon="truck" :href="route('admin.shipments.create', ['order' => $order->id])">Jadwalkan</x-button>
                @endif
            </x-slot:actions>
        @endif
    </x-page-head>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if ($status === App\Enums\OrderStatus::Dibatalkan)
                <x-flash type="warning" :message="'Dibatalkan '.($order->canceller?->isAdmin() ? 'oleh '.$order->canceller->name.' (admin)' : 'oleh pembeli').' pada '.waktu($order->cancelled_at).($order->cancel_reason ? '. Alasan: '.$order->cancel_reason : '.')" />
            @endif

            {{-- Offer form (R2): only while the order can receive an offer. --}}
            @if ($status->canReceiveOffer())
                <x-card :title="$order->offers->isEmpty() ? 'Kirim penawaran harga' : 'Kirim penawaran baru'">
                    @if ($status === App\Enums\OrderStatus::DitolakPembeli && $order->offers->first()?->reject_reason)
                        <p class="mb-4 rounded-md border border-line bg-surface-muted px-4 py-3">
                            <span class="font-bold">Alasan pembeli menolak:</span> {{ $order->offers->first()->reject_reason }}
                        </p>
                    @endif
                    <form
                        method="POST"
                        action="{{ route('admin.orders.offers.store', $order) }}"
                        class="grid gap-4 md:grid-cols-2"
                        x-data="{
                            qty: {{ (float) $order->qty_kg }},
                            price: @js((string) old('price_per_kg', '')),
                            // Keep in sync with App\Http\Requests\Concerns\ParsesIndonesianNumbers::parseIndonesianNumber():
                            // strip Rp, dots group thousands, a comma is the decimal mark.
                            parsePrice(value) {
                                let v = String(value).trim().replace(/^Rp\.?\s*/i, '');
                                v = /^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(v) ? v.replace(/\./g, '').replace(',', '.') : v.replace(',', '.');
                                return /^-?\d+(\.\d+)?$/.test(v) ? parseFloat(v) : NaN;
                            },
                            get total() {
                                const p = this.parsePrice(this.price);
                                return Number.isFinite(p) && p > 0 ? Math.round(this.qty * p * 100) / 100 : null;
                            },
                            rupiah(v) { return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(v); },
                        }"
                    >
                        @csrf
                        <x-input name="price_per_kg" label="Harga per kg (Rp)" inputmode="decimal" autocomplete="off" placeholder="mis. 5.600" x-model="price" required />
                        <x-input name="valid_until" label="Berlaku hingga" type="date" :value="$defaultValidUntil" :min="today()->toDateString()" help="Bawaan dari pengaturan; penawaran kedaluwarsa setelah tanggal ini." required />
                        <div class="rounded-md border border-line bg-surface-muted px-4 py-3 md:col-span-2" aria-live="polite">
                            <p class="text-[13px] font-bold text-ink-muted">Total untuk {{ kg($order->qty_kg) }}</p>
                            <p class="mt-1 text-2xl font-bold tabular" x-text="total === null ? '—' : rupiah(total)">—</p>
                        </div>
                        <x-textarea name="admin_note" label="Catatan untuk pembeli" rows="2" placeholder="mis. harga sudah termasuk ongkos kirim" class="md:col-span-2" />
                        <div class="flex justify-end md:col-span-2">
                            <x-button variant="primary" icon="send">Kirim penawaran</x-button>
                        </div>
                    </form>
                </x-card>
            @elseif ($open)
                <x-card title="Penawaran terbuka">
                    <x-slot:actions><x-chip :status="$open->status" /></x-slot:actions>
                    <dl class="space-y-2 tabular">
                        <div class="flex justify-between gap-4"><dt class="text-ink-muted">Harga / kg</dt><dd class="font-bold">{{ rupiah($open->price_per_kg) }}</dd></div>
                        <div class="flex justify-between gap-4 border-t border-line pt-2"><dt class="font-bold">Total</dt><dd class="text-lg font-bold">{{ rupiah($open->total_amount) }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-ink-muted">Berlaku hingga</dt><dd>{{ tanggal($open->valid_until) }}{{ $open->isPastValidity() ? ' (sudah lewat)' : '' }}</dd></div>
                    </dl>
                    <p class="mt-4 text-ink-muted">Menunggu respons pembeli. Penawaran baru dapat dikirim setelah pembeli menolak atau penawaran ini kedaluwarsa.</p>
                </x-card>
            @elseif ($status->hasDealPrice())
                <x-card title="Harga disepakati">
                    <dl class="space-y-2 tabular">
                        <div class="flex justify-between gap-4"><dt class="text-ink-muted">Harga / kg</dt><dd class="font-bold">{{ rupiah($order->agreed_price_per_kg) }}</dd></div>
                        <div class="flex justify-between gap-4 border-t border-line pt-2"><dt class="font-bold">Total</dt><dd class="text-lg font-bold">{{ rupiah($order->total_amount) }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-ink-muted">Disetujui</dt><dd>{{ waktu($order->approved_at) }}</dd></div>
                    </dl>
                </x-card>
            @endif

            @includeIf('admin.shipments.partials.order-shipments', ['order' => $order])
            @includeIf('admin.payments.partials.order-payments', ['order' => $order])

            <x-card title="Riwayat penawaran" :padding="false">
                @if ($order->offers->isEmpty())
                    <x-empty-state icon="hand-coins" title="Belum ada penawaran">Penawaran yang dikirim akan tercatat di sini.</x-empty-state>
                @else
                    <x-data-table :headers="['Dikirim', ['label' => 'Harga / kg', 'align' => 'right'], ['label' => 'Total', 'align' => 'right'], 'Berlaku hingga', 'Status', 'Keterangan']">
                        @foreach ($order->offers as $offer)
                            <tr>
                                <td>{{ waktu($offer->created_at) }}</td>
                                <td class="text-right">{{ rupiah($offer->price_per_kg) }}</td>
                                <td class="text-right">{{ rupiah($offer->total_amount) }}</td>
                                <td>{{ tanggal($offer->valid_until) }}</td>
                                <td><x-chip :status="$offer->status" /></td>
                                <td class="max-w-xs whitespace-normal! break-words">
                                    {{ $offer->reject_reason ? 'Alasan: '.$offer->reject_reason : ($offer->admin_note ?: '—') }}
                                </td>
                            </tr>
                        @endforeach
                    </x-data-table>
                @endif
            </x-card>
        </div>

        <div class="min-w-0 space-y-6">
            <x-card title="Rincian pesanan">
                <dl class="space-y-3">
                    <div class="grid grid-cols-2 gap-3 tabular">
                        <div>
                            <dt class="text-[13px] text-ink-muted">Jumlah dipesan</dt>
                            <dd class="text-lg font-bold">{{ kg($order->qty_kg) }}</dd>
                        </div>
                        <div>
                            <dt class="text-[13px] text-ink-muted">Stok tersedia</dt>
                            <dd @class(['text-lg font-bold', 'text-danger' => $short && ! $status->isAllocated()])>{{ kg($available) }}</dd>
                        </div>
                    </div>
                    @if ($short && ! $status->isAllocated() && ! $status->isFinal())
                        <dd><x-chip label="Stok tidak cukup untuk pesanan ini" chip="attention" /></dd>
                    @elseif ($status->isAllocated())
                        <dd class="text-[13px] text-ink-muted">Jumlah ini sudah dialokasikan dan tidak termasuk stok tersedia.</dd>
                    @endif
                    <div><dt class="text-[13px] text-ink-muted">Kabupaten tujuan</dt><dd>{{ $order->destination_regency }}</dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Alamat tujuan</dt><dd class="break-words whitespace-pre-line">{{ $order->destination_address }}</dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Tanggal kirim yang diinginkan</dt><dd>{{ tanggal($order->requested_date) }}</dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Catatan pembeli</dt><dd class="break-words whitespace-pre-line">{{ $order->notes ?: '—' }}</dd></div>
                </dl>
            </x-card>

            <x-card title="Pelanggan">
                <x-slot:actions><x-button variant="ghost" :href="route('admin.customers.show', $order->customer)">Lihat</x-button></x-slot:actions>
                <dl class="space-y-3">
                    <div><dt class="text-[13px] text-ink-muted">Nama</dt><dd class="font-bold">{{ $order->customer->name }}</dd></div>
                    @if ($order->customer->business_name)
                        <div><dt class="text-[13px] text-ink-muted">Usaha</dt><dd>{{ $order->customer->business_name }}</dd></div>
                    @endif
                    <div><dt class="text-[13px] text-ink-muted">Telepon</dt><dd class="tabular">{{ $order->customer->phone }}</dd></div>
                </dl>
            </x-card>
        </div>
    </div>

    @if ($status->isCancellableByAdmin())
        <x-modal name="cancel-order" :title="$status->hasDealPrice() ? 'Batalkan pesanan?' : 'Tolak pesanan?'" max-width="md" :show="$errors->has('cancel_reason')" focusable>
            <p class="mb-4">
                Pesanan {{ $order->code }} akan dibatalkan dan pembeli diberi tahu.
                @if ($status->isAllocated())
                    Alokasi {{ kg($order->qty_kg) }} dilepas kembali ke stok tersedia{{ $order->shipment ? ' dan jadwal pengirimannya dibatalkan' : '' }}.
                @endif
                Langkah ini tidak dapat diurungkan.
            </p>
            <form id="cancel-order-form" method="POST" action="{{ route('admin.orders.cancel', $order) }}" class="text-ink">
                @csrf
                <x-textarea name="cancel_reason" label="Alasan" rows="2" placeholder="mis. stok tidak mencukupi" required />
            </form>
            <x-slot:footer>
                <x-button type="button" x-on:click="$dispatch('close')">Kembali</x-button>
                <x-button variant="danger" form="cancel-order-form">Ya, {{ $status->hasDealPrice() ? 'batalkan' : 'tolak' }}</x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</x-app-layout>
