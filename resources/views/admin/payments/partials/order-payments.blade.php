{{--
    Payments of one order on the admin order page (A-09): paid, balance and
    status (computed by PaymentService), the history with proofs, record and
    delete (latest only). Receives $order; shown once the order has a deal price.
--}}
@if ($order->total_amount !== null)
    @php
        $paymentSummary = app(App\Services\PaymentService::class)->summary($order);
        $paymentRows = $order->payments()->with('recorder:id,name')->get();
        $latestPayment = $paymentRows->sortByDesc('id')->first();
        $owes = bccomp($paymentSummary['balance'], '0', 2) > 0;
        $cancelledOrder = $order->status === App\Enums\OrderStatus::Dibatalkan;
    @endphp
    <x-card title="Pembayaran" :padding="false">
        <x-slot:actions>
            <x-chip :status="$paymentSummary['status']" />
            @if ($owes)
                <x-button type="button" icon="wallet" x-data
                    x-on:click="$dispatch('payment-order', {{ Js::from(['id' => $order->id, 'code' => $order->code, 'customer' => $order->customer->displayName(), 'balance' => rupiah($paymentSummary['balance']), 'balanceValue' => $paymentSummary['balance']]) }}); $dispatch('open-modal', 'record-payment')">
                    Catat pembayaran
                </x-button>
            @endif
        </x-slot:actions>

        <dl class="grid gap-2 px-6 pb-4 tabular sm:grid-cols-3 sm:gap-4">
            <div class="flex items-baseline justify-between gap-4 sm:block"><dt class="text-[13px] text-ink-muted">Total</dt><dd class="font-bold whitespace-nowrap">{{ rupiah($paymentSummary['total']) }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 sm:block"><dt class="text-[13px] text-ink-muted">Dibayar</dt><dd class="font-bold whitespace-nowrap text-primary">{{ rupiah($paymentSummary['paid']) }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 sm:block"><dt class="text-[13px] text-ink-muted">Sisa</dt><dd @class(['font-bold whitespace-nowrap', 'text-warning' => $owes])>{{ rupiah($paymentSummary['balance']) }}</dd></div>
        </dl>
        @if ($cancelledOrder)
            <p class="px-6 pb-4 text-[13px] text-ink-muted">Pesanan dibatalkan; tidak dihitung dalam sisa tagihan. Pembayaran yang sudah masuk tetap tercatat.</p>
        @endif

        @if ($paymentRows->isEmpty())
            <div class="border-t border-line">
                <x-empty-state icon="wallet" title="Belum ada pembayaran">Catat setiap transfer dari pembeli, penuh atau sebagian.</x-empty-state>
            </div>
        @else
            <div class="border-t border-line">
                <x-data-table :headers="['Tanggal', ['label' => 'Jumlah', 'align' => 'right'], 'Bank', 'Referensi', 'Bukti', 'Dicatat oleh', '']">
                    @foreach ($paymentRows as $payment)
                        <tr>
                            <td>{{ tanggal($payment->paid_at) }}</td>
                            <td class="text-right font-bold">{{ rupiah($payment->amount) }}</td>
                            <td>{{ $payment->bank_name }}</td>
                            <td>{{ $payment->reference_no ?: '—' }}</td>
                            <td>
                                @if ($payment->proof_path)
                                    <a href="{{ route('admin.payments.proof', $payment) }}" target="_blank" rel="noopener" class="font-bold text-primary hover:underline">Lihat</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $payment->recorder?->name ?? '—' }}</td>
                            <td class="text-right">
                                @if ($payment->is($latestPayment))
                                    <x-button variant="ghost" type="button" icon="trash-2" class="text-danger!" x-data x-on:click="$dispatch('open-modal', 'delete-payment')" aria-label="Hapus pembayaran {{ tanggal($payment->paid_at) }}">Hapus</x-button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-data-table>
            </div>
        @endif
    </x-card>

    @include('admin.payments.partials.record-modal')

    @if ($latestPayment)
        <x-modal name="delete-payment" title="Hapus pembayaran?" max-width="md" focusable>
            <p>
                Pembayaran {{ rupiah($latestPayment->amount) }} tanggal {{ tanggal($latestPayment->paid_at) }} ({{ $latestPayment->bank_name }}) dihapus{{ $latestPayment->proof_path ? ' beserta bukti transfernya' : '' }}.
                Sisa tagihan menjadi {{ rupiah(bcadd($paymentSummary['balance'], (string) $latestPayment->amount, 2)) }} dan pembeli diberi tahu.
            </p>
            <p class="mt-2 text-[13px]">Hanya pembayaran terakhir yang dapat dihapus.</p>
            <form id="delete-payment-form" method="POST" action="{{ route('admin.payments.destroy', $latestPayment) }}" class="hidden">
                @csrf
                @method('DELETE')
            </form>
            <x-slot:footer>
                <x-button type="button" x-on:click="$dispatch('close')">Batal</x-button>
                <x-button variant="danger" form="delete-payment-form">Ya, hapus</x-button>
            </x-slot:footer>
        </x-modal>
    @endif
@endif
