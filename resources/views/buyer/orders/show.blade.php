{{--
    Buyer order detail (B-05, B-06, B-07, B-09). Slots, filled by partials when they exist:
      partials/offer-card  (T3.4) the open offer with Setujui / Tolak
      partials/shipment    (T4.3) the delivery timeline
      partials/payments    (T4.6) payments and the remaining balance
    Each partial receives $order. No price appears before an offer exists.
--}}
@php
    $buyer = App\Enums\Role::Pembeli;
    $status = $order->status;
    $latest = $order->latestOffer;
@endphp
<x-app-layout :title="'Pesanan '.$order->code">
    <x-page-head :title="$order->code" :help="'Dipesan '.waktu($order->created_at)">
        <div class="flex flex-wrap items-center gap-2">
            <x-button variant="ghost" icon="arrow-left" :href="route('buyer.orders.index')" class="-ml-2.5">Pesanan saya</x-button>
            <x-chip :status="$status" :for="$buyer" :label="$status->labelFor($buyer)" />
        </div>
        @if ($status->isCancellableByBuyer())
            <x-slot:actions>
                <x-button variant="danger" type="button" icon="circle-x" x-data x-on:click="$dispatch('open-modal', 'cancel-order')">Batalkan pesanan</x-button>
            </x-slot:actions>
        @endif
    </x-page-head>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if ($status === App\Enums\OrderStatus::Ditawarkan)
                @includeIf('buyer.orders.partials.offer-card', ['order' => $order])
            @endif

            @if ($status === App\Enums\OrderStatus::MenungguPenawaran)
                <x-flash type="info" :message="$latest?->status === App\Enums\OfferStatus::Expired
                    ? 'Penawaran sebelumnya sudah kedaluwarsa. Admin akan mengirim penawaran baru.'
                    : 'Admin sedang menyiapkan penawaran harga untuk pesanan ini. Anda akan mendapat notifikasi.'" />
            @elseif ($status === App\Enums\OrderStatus::DitolakPembeli)
                <x-flash type="info" message="Anda menolak penawaran terakhir. Admin dapat mengirim penawaran baru, atau Anda dapat membatalkan pesanan." />
            @elseif ($status === App\Enums\OrderStatus::Dibatalkan)
                <x-flash type="warning" :message="'Pesanan dibatalkan '.($order->canceller?->isAdmin() ? 'oleh admin' : 'oleh Anda').' pada '.waktu($order->cancelled_at).($order->cancel_reason ? '. Alasan: '.$order->cancel_reason : '.')" />
            @endif

            @if ($status->hasDealPrice())
                <x-card title="Harga disepakati">
                    <dl class="space-y-2 tabular">
                        <div class="flex justify-between gap-4"><dt class="text-ink-muted">Jumlah</dt><dd class="font-bold">{{ kg($order->qty_kg) }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-ink-muted">Harga / kg</dt><dd class="font-bold">{{ rupiah($order->agreed_price_per_kg) }}</dd></div>
                        <div class="flex justify-between gap-4 border-t border-line pt-2"><dt class="font-bold">Total</dt><dd class="text-lg font-bold">{{ rupiah($order->total_amount) }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-ink-muted">Disetujui</dt><dd>{{ waktu($order->approved_at) }}</dd></div>
                    </dl>
                </x-card>
            @endif

            @includeIf('buyer.orders.partials.shipment', ['order' => $order])
            @includeIf('buyer.orders.partials.payments', ['order' => $order])
        </div>

        <x-card title="Rincian pesanan" class="min-w-0">
            <dl class="space-y-3">
                <div><dt class="text-[13px] text-ink-muted">Jumlah</dt><dd class="font-bold tabular">{{ kg($order->qty_kg) }} <span class="font-normal text-ink-muted">({{ ton($order->qty_kg) }})</span></dd></div>
                <div><dt class="text-[13px] text-ink-muted">Kabupaten tujuan</dt><dd>{{ $order->destination_regency }}</dd></div>
                <div><dt class="text-[13px] text-ink-muted">Alamat tujuan</dt><dd class="break-words whitespace-pre-line">{{ $order->destination_address }}</dd></div>
                <div><dt class="text-[13px] text-ink-muted">Tanggal kirim yang diinginkan</dt><dd>{{ tanggal($order->requested_date) }}</dd></div>
                <div><dt class="text-[13px] text-ink-muted">Catatan</dt><dd class="break-words whitespace-pre-line">{{ $order->notes ?: '—' }}</dd></div>
            </dl>
        </x-card>
    </div>

    @if ($status->isCancellableByBuyer())
        <x-modal name="cancel-order" title="Batalkan pesanan?" max-width="md" :show="$errors->has('cancel_reason')" focusable>
            <p class="mb-4">Pesanan {{ $order->code }} akan dibatalkan{{ $order->openOffer ? ' dan penawaran yang terbuka dianggap ditolak' : '' }}. Langkah ini tidak dapat diurungkan.</p>
            <form id="cancel-order-form" method="POST" action="{{ route('buyer.orders.cancel', $order) }}" class="text-ink">
                @csrf
                <x-textarea name="cancel_reason" label="Alasan (opsional)" rows="2" placeholder="mis. kebutuhan berubah" />
            </form>
            <x-slot:footer>
                <x-button type="button" x-on:click="$dispatch('close')">Kembali</x-button>
                <x-button variant="danger" form="cancel-order-form">Ya, batalkan</x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</x-app-layout>
