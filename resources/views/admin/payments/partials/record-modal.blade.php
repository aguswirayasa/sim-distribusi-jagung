{{--
    Record-payment modal (A-09), shared by the payments page and the admin
    order page. A trigger sets the order and opens it:

        x-on:click="$dispatch('payment-order', @js($payload)); $dispatch('open-modal', 'record-payment')"

    where $payload = ['id', 'code', 'customer', 'balance' (formatted), 'balanceValue' (plain number)].
    After a failed submit it reopens on the same order with its errors.
--}}
@php
    $reopen = $errors->any() && old('_form') === 'payment';
    $initialOrder = $reopen ? App\Models\Order::with('customer')->find(old('order_id')) : null;
    $initial = $initialOrder ? [
        'id' => $initialOrder->id,
        'code' => $initialOrder->code,
        'customer' => $initialOrder->customer->displayName(),
        'balance' => rupiah(app(App\Services\PaymentService::class)->balance($initialOrder)),
        'balanceValue' => app(App\Services\PaymentService::class)->balance($initialOrder),
    ] : ['id' => null, 'code' => '', 'customer' => '', 'balance' => '', 'balanceValue' => ''];
@endphp
<x-modal name="record-payment" title="Catat pembayaran" max-width="lg" :show="$reopen" focusable>
    <div x-data="{ order: @js($initial) }" x-on:payment-order.window="order = $event.detail">
        <div class="mb-4 rounded-md border border-line bg-surface-muted px-4 py-3 text-ink">
            <p class="font-bold"><span x-text="order.code">{{ $initial['code'] }}</span> · <span x-text="order.customer">{{ $initial['customer'] }}</span></p>
            <p class="mt-0.5 text-[13px] text-ink-muted tabular">Sisa tagihan <span class="font-bold text-ink" x-text="order.balance">{{ $initial['balance'] }}</span></p>
        </div>

        <form id="record-payment-form" method="POST" action="{{ route('admin.payments.store') }}" enctype="multipart/form-data" class="grid gap-4 text-ink sm:grid-cols-2">
            @csrf
            <input type="hidden" name="_form" value="payment">
            <input type="hidden" name="order_id" :value="order.id" value="{{ $initial['id'] }}">

            <div class="sm:col-span-2">
                <x-input name="amount" label="Jumlah (Rp)" inputmode="decimal" autocomplete="off" placeholder="mis. 20.000.000" help="Boleh sebagian. Tidak boleh melebihi sisa tagihan." required />
                <button type="button" class="mt-1.5 text-[13px] font-bold text-primary hover:underline" x-on:click="$el.closest('form').querySelector('[name=amount]').value = order.balanceValue">Isi sisa tagihan</button>
            </div>
            <x-input name="paid_at" label="Tanggal bayar" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required />
            <x-input name="bank_name" label="Bank" placeholder="mis. BRI" required />
            <x-input name="reference_no" label="Nomor referensi" placeholder="Opsional" class="sm:col-span-2" />
            <x-input name="proof" label="Bukti transfer" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" help="Opsional. JPG, PNG, WEBP atau PDF, paling besar 4 MB." class="sm:col-span-2" />
            <x-textarea name="payment_notes" label="Catatan" rows="2" placeholder="Opsional" class="sm:col-span-2" />
        </form>
    </div>
    <x-slot:footer>
        <x-button type="button" x-on:click="$dispatch('close')">Batal</x-button>
        <x-button variant="primary" form="record-payment-form" icon="wallet">Simpan pembayaran</x-button>
    </x-slot:footer>
</x-modal>
