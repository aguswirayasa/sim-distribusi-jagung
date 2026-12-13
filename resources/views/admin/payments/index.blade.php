{{--
    A-09 Pembayaran: what each customer still owes, order by order, then the
    payment history. Paid, balance and status are computed by PaymentService.
--}}
@php($payments = app(App\Services\PaymentService::class))
<x-app-layout title="Pembayaran">
    <x-page-head title="Pembayaran" help="Transfer dari pembeli dicatat di sini, penuh atau sebagian. Sisa tagihan dihitung otomatis." />

    <section class="grid gap-4 sm:grid-cols-2" aria-label="Ringkasan sisa tagihan">
        <x-stat label="Total sisa tagihan" :value="rupiah($outstanding)" :hint="$orderCount.' pesanan belum lunas'" />
        <x-stat label="Pembeli dengan tagihan" :value="$groups->count()" hint="Pesanan yang dibatalkan tidak dihitung." />
    </section>

    <x-card title="Sisa tagihan per pelanggan" :padding="false">
        @if ($groups->isEmpty())
            <x-empty-state icon="wallet" title="Semua pesanan sudah lunas">
                Pesanan yang sudah disetujui dan belum lunas akan tampil di sini.
                <x-slot:action><x-button :href="route('admin.orders.index')" icon="clipboard-list">Lihat pesanan</x-button></x-slot:action>
            </x-empty-state>
        @else
            <div class="divide-y divide-line border-t border-line">
                @foreach ($groups as $group)
                    <section aria-label="{{ $group['customer']->displayName() }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-6 pt-4">
                            <h3 class="min-w-0 font-bold">
                                <a href="{{ route('admin.customers.show', $group['customer']) }}" class="text-primary hover:underline">{{ $group['customer']->name }}</a>
                                @if ($group['customer']->business_name)
                                    <span class="font-normal text-ink-muted">· {{ $group['customer']->business_name }}</span>
                                @endif
                            </h3>
                            <p class="tabular"><span class="text-[13px] text-ink-muted">Sisa</span> <span class="font-bold">{{ rupiah($group['balance']) }}</span></p>
                        </div>
                        <x-data-table :headers="['Pesanan', 'Status pesanan', ['label' => 'Total', 'align' => 'right'], ['label' => 'Dibayar', 'align' => 'right'], ['label' => 'Sisa', 'align' => 'right'], 'Pembayaran', '']">
                            @foreach ($group['orders'] as $order)
                                @php($summary = $payments->summary($order))
                                <tr>
                                    <td class="font-bold"><a href="{{ route('admin.orders.show', $order) }}" class="text-primary hover:underline">{{ $order->code }}</a></td>
                                    <td><x-chip :status="$order->status" /></td>
                                    <td class="text-right">{{ rupiah($summary['total']) }}</td>
                                    <td class="text-right">{{ rupiah($summary['paid']) }}</td>
                                    <td class="text-right font-bold">{{ rupiah($summary['balance']) }}</td>
                                    <td><x-chip :status="$summary['status']" /></td>
                                    <td class="text-right">
                                        <x-button type="button" icon="wallet" x-data
                                            x-on:click="$dispatch('payment-order', {{ Js::from(['id' => $order->id, 'code' => $order->code, 'customer' => $group['customer']->displayName(), 'balance' => rupiah($summary['balance']), 'balanceValue' => $summary['balance']]) }}); $dispatch('open-modal', 'record-payment')"
                                            aria-label="Catat pembayaran {{ $order->code }}">
                                            Catat pembayaran
                                        </x-button>
                                    </td>
                                </tr>
                            @endforeach
                        </x-data-table>
                    </section>
                @endforeach
            </div>
        @endif
    </x-card>

    <x-card title="Riwayat pembayaran" :padding="false">
        @if ($history->isEmpty())
            <x-empty-state icon="receipt" title="Belum ada pembayaran">
                Pembayaran yang dicatat akan tampil di sini.
                <x-slot:action><x-button :href="route('admin.reports.index', ['tab' => 'pembayaran'])" icon="file-text">Lihat laporan pembayaran</x-button></x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Tanggal', 'Pesanan', 'Pelanggan', 'Bank', 'Referensi', ['label' => 'Jumlah', 'align' => 'right'], 'Bukti', 'Dicatat oleh']">
                @foreach ($history as $payment)
                    <tr>
                        <td>{{ tanggal($payment->paid_at) }}</td>
                        <td class="font-bold"><a href="{{ route('admin.orders.show', $payment->order_id) }}" class="text-primary hover:underline">{{ $payment->order->code }}</a></td>
                        <td class="max-w-48 whitespace-normal! break-words max-md:max-w-none">{{ $payment->order->customer->displayName() }}</td>
                        <td>{{ $payment->bank_name }}</td>
                        <td>{{ $payment->reference_no ?: '—' }}</td>
                        <td class="text-right font-bold">{{ rupiah($payment->amount) }}</td>
                        <td>
                            @if ($payment->proof_path)
                                <a href="{{ route('admin.payments.proof', $payment) }}" target="_blank" rel="noopener" class="font-bold text-primary hover:underline">Lihat</a>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $payment->recorder?->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($history->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $history->links() }}</div>
            @endif
        @endif
    </x-card>

    @include('admin.payments.partials.record-modal')
</x-app-layout>
