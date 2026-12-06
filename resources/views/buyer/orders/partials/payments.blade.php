{{--
    B-07 payments on the buyer's order page (T4.6): total, paid, balance and
    status (computed), each recorded transfer with its proof, and the bank
    accounts from Settings while something is still owed. Receives $order.
--}}
@if ($order->total_amount !== null)
    @php
        $paymentSummary = app(App\Services\PaymentService::class)->summary($order);
        $paymentRows = $order->payments;
        $owes = bccomp($paymentSummary['balance'], '0', 2) > 0;
        $cancelledOrder = $order->status === App\Enums\OrderStatus::Dibatalkan;
        $accounts = App\Support\Settings::bankAccounts();
    @endphp
    <x-card title="Pembayaran">
        <x-slot:actions><x-chip :status="$paymentSummary['status']" /></x-slot:actions>

        <dl class="grid gap-2 tabular sm:grid-cols-3 sm:gap-4">
            <div class="flex items-baseline justify-between gap-4 sm:block"><dt class="text-[13px] text-ink-muted">Total</dt><dd class="font-bold whitespace-nowrap">{{ rupiah($paymentSummary['total']) }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 sm:block"><dt class="text-[13px] text-ink-muted">Sudah dibayar</dt><dd class="font-bold whitespace-nowrap text-primary">{{ rupiah($paymentSummary['paid']) }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 sm:block"><dt class="text-[13px] text-ink-muted">Sisa tagihan</dt><dd @class(['font-bold whitespace-nowrap', 'text-warning' => $owes && ! $cancelledOrder])>{{ rupiah($paymentSummary['balance']) }}</dd></div>
        </dl>

        @if ($paymentRows->isNotEmpty())
            <ul class="mt-4 divide-y divide-line border-t border-line">
                @foreach ($paymentRows as $payment)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3">
                        <div class="min-w-0">
                            <p class="font-bold tabular">{{ rupiah($payment->amount) }}</p>
                            <p class="text-[13px] text-ink-muted">{{ tanggal($payment->paid_at) }} · {{ $payment->bank_name }}@if ($payment->reference_no) · {{ $payment->reference_no }}@endif</p>
                        </div>
                        @if ($payment->proof_path)
                            <a href="{{ route('buyer.payments.proof', $payment) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-sm font-bold text-primary hover:underline">
                                <x-lucide-paperclip class="size-4" aria-hidden="true" /> Bukti transfer
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($cancelledOrder)
            <p class="mt-4 text-[13px] text-ink-muted">Pesanan ini dibatalkan. Hubungi admin untuk pembayaran yang sudah masuk.</p>
        @elseif ($owes)
            <div class="mt-4 rounded-md border border-line bg-surface-muted px-4 py-3">
                <p class="font-bold">Transfer ke rekening</p>
                @if ($accounts)
                    <ul class="mt-2 space-y-2">
                        @foreach ($accounts as $account)
                            <li>
                                <span class="font-bold">{{ $account['bank'] }}</span>
                                <span class="tabular">{{ $account['account_number'] }}</span>
                                <span class="block text-[13px] text-ink-muted">a.n. {{ $account['account_name'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-1 text-ink-muted">Hubungi admin untuk nomor rekening.</p>
                @endif
                <p class="mt-2 text-[13px] text-ink-muted">Cantumkan {{ $order->code }} di berita transfer. Admin mencatat pembayaran setelah dana diterima, lalu Anda mendapat notifikasi.</p>
            </div>
        @endif
    </x-card>
@endif
