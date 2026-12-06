{{--
    B-05 buyer offer card (docs/preview "Tampilan pembeli"). Included by
    buyer/orders/show while the order is Ditawarkan. An offer past its
    valid-until date shows no buttons: it is about to expire (T3.6).
--}}
@php($offer = $order->openOffer)
@if ($offer)
    @php($expired = $offer->isPastValidity())
    <section class="card space-y-4" aria-labelledby="offer-title">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="offer-title" class="text-lg font-bold">Penawaran harga</h2>
            @if ($expired)
                <x-chip label="Kedaluwarsa" chip="neutral" />
            @else
                <x-chip :status="$order->status" :for="App\Enums\Role::Pembeli" :label="$order->status->labelFor(App\Enums\Role::Pembeli)" />
            @endif
        </div>
        <p class="text-ink-muted">Penawaran harga untuk <b class="text-ink">{{ $order->code }}</b></p>
        <dl class="space-y-2 tabular">
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">Jumlah</dt><dd class="font-bold">{{ kg($order->qty_kg) }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">Harga / kg</dt><dd class="font-bold">{{ rupiah($offer->price_per_kg) }}</dd></div>
            <div class="flex justify-between gap-4 border-t border-line pt-2"><dt class="font-bold">Total</dt><dd class="text-lg font-bold">{{ rupiah($offer->total_amount) }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-ink-muted">Berlaku hingga</dt><dd>{{ tanggal($offer->valid_until) }}</dd></div>
        </dl>
        @if ($offer->admin_note)
            <p class="rounded-md border border-line bg-surface-muted px-4 py-3"><span class="font-bold">Catatan admin:</span> {{ $offer->admin_note }}</p>
        @endif

        @if ($expired)
            <p class="text-ink-muted">Penawaran ini sudah lewat masa berlakunya. Admin akan mengirim penawaran baru.</p>
        @else
            <div class="flex flex-col gap-2 sm:flex-row">
                <x-button type="button" variant="primary" icon="check" class="sm:flex-1" x-data x-on:click="$dispatch('open-modal', 'accept-offer')">Setujui harga</x-button>
                <x-button type="button" icon="x" class="sm:flex-1" x-data x-on:click="$dispatch('open-modal', 'reject-offer')">Tolak</x-button>
            </div>

            <x-modal name="accept-offer" title="Setujui penawaran?" max-width="md" focusable>
                <p>Anda menyetujui {{ kg($order->qty_kg) }} dengan harga {{ rupiah($offer->price_per_kg) }}/kg, total <b class="text-ink">{{ rupiah($offer->total_amount) }}</b>. Stok akan disiapkan dan pesanan tidak dapat dibatalkan dari aplikasi setelah ini.</p>
                <form id="accept-offer-form" method="POST" action="{{ route('buyer.offers.accept', $offer) }}">@csrf</form>
                <x-slot:footer>
                    <x-button type="button" x-on:click="$dispatch('close')">Kembali</x-button>
                    <x-button variant="primary" form="accept-offer-form" icon="check">Ya, setujui</x-button>
                </x-slot:footer>
            </x-modal>

            <x-modal name="reject-offer" title="Tolak penawaran?" max-width="md" :show="$errors->has('reject_reason')" focusable>
                <p class="mb-4">Admin dapat mengirim penawaran baru setelah Anda menolak.</p>
                <form id="reject-offer-form" method="POST" action="{{ route('buyer.offers.reject', $offer) }}" class="text-ink">
                    @csrf
                    <x-input name="reject_reason" label="Alasan menolak (opsional)" placeholder="mis. harga terlalu tinggi" />
                </form>
                <x-slot:footer>
                    <x-button type="button" x-on:click="$dispatch('close')">Kembali</x-button>
                    <x-button variant="danger" form="reject-offer-form">Tolak penawaran</x-button>
                </x-slot:footer>
            </x-modal>
        @endif
    </section>
@endif
