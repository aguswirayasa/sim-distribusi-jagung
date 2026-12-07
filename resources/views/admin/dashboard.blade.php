{{--
    A-01 admin dashboard, in the DESIGN §4 order: 1) available stock,
    2) Perlu tindakan, 3) sisa tagihan (receivables), 4) kg per month (Chart.js), 5) latest
    orders. Each "Perlu tindakan" count links to the filtered list that
    already exists. Every figure comes from ReportService::adminDashboard().
--}}
@php
    $today = today()->toDateString();
    $hasShipped = bccomp($monthly_total, '0', 2) > 0;
    $actions = [
        ['label' => 'Pesanan menunggu penawaran', 'count' => $awaiting_offer, 'chip' => 'attention', 'href' => route('admin.orders.index', ['status' => App\Http\Controllers\Admin\OrderController::AWAITING_OFFER])],
        ['label' => 'Penawaran menunggu jawaban pembeli', 'count' => $awaiting_reply, 'chip' => 'neutral', 'href' => route('admin.orders.index', ['status' => App\Enums\OrderStatus::Ditawarkan->value])],
        ['label' => 'Disetujui, belum dijadwalkan', 'count' => $to_schedule, 'chip' => 'attention', 'href' => route('admin.orders.index', ['status' => App\Enums\OrderStatus::Disetujui->value])],
        ['label' => 'Pengiriman hari ini', 'count' => $deliveries_today, 'chip' => 'active', 'href' => route('admin.shipments.index', ['dari' => $today, 'sampai' => $today])],
        ['label' => 'Pengiriman minggu ini', 'count' => $deliveries_week, 'chip' => 'neutral', 'href' => route('admin.shipments.index', ['dari' => $week[0], 'sampai' => $week[1]])],
    ];
    $payments = app(App\Services\PaymentService::class);
@endphp

<x-app-layout title="Dasbor">
    <x-page-head title="Dasbor" help="Ringkasan stok, pesanan, dan pengiriman hari ini.">
        <x-slot:actions>
            <x-button icon="plus" :href="route('admin.stock.index')">Catat stok masuk</x-button>
            <x-button variant="primary" icon="truck" :href="route('admin.shipments.index')">Jadwalkan pengiriman</x-button>
        </x-slot:actions>
    </x-page-head>

    <section class="grid grid-cols-1 gap-4 lg:grid-cols-3" aria-label="Stok dan tindakan">
        <x-stat
            class="lg:col-span-2"
            label="Stok tersedia"
            :value="format_id_number($stock['available'])"
            unit="kg"
            :hint="bccomp($stock['on_hand'], '0', 2) > 0 ? ton($stock['available']).' siap dijual' : 'Belum ada stok. Catat stok masuk dari petani.'"
            display
        >
            @if ($stock_low)
                <x-chip chip="attention" class="mt-3">Stok menipis</x-chip>
            @endif
            <dl class="mt-6 grid grid-cols-2 gap-4 border-t border-line pt-4 tabular">
                <div>
                    <dt class="text-xs text-ink-muted">Di gudang</dt>
                    <dd class="text-lg font-bold">{{ kg($stock['on_hand']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">Dialokasikan ke pesanan disetujui</dt>
                    <dd class="text-lg font-bold">{{ kg($stock['allocated']) }}</dd>
                </div>
            </dl>
        </x-stat>

        <x-card title="Perlu tindakan">
            <ul class="-mx-2 space-y-1">
                @foreach ($actions as $action)
                    <li>
                        <a href="{{ $action['href'] }}" class="flex min-h-[40px] items-center justify-between gap-3 rounded-md px-2 hover:bg-surface-muted">
                            <span>{{ $action['label'] }}</span>
                            <x-chip :chip="$action['count'] > 0 ? $action['chip'] : 'neutral'" class="tabular">{{ $action['count'] }}</x-chip>
                        </a>
                    </li>
                @endforeach
                <li class="border-t border-line pt-1">
                    <a href="{{ route('admin.payments.index') }}" class="flex min-h-[48px] items-center justify-between gap-3 rounded-md px-2 hover:bg-surface-muted">
                        <span>
                            Total sisa tagihan
                            <span class="block text-[13px] text-ink-muted">{{ $receivable_count }} pesanan belum lunas</span>
                        </span>
                        <span @class(['font-bold tabular whitespace-nowrap', 'text-warning' => $receivable_count > 0])>{{ rupiah($outstanding) }}</span>
                    </a>
                </li>
            </ul>
        </x-card>
    </section>

    <x-card title="Jagung terkirim per bulan">
        <x-slot:actions>
            <span class="text-[13px] text-ink-muted">6 bulan terakhir · {{ kg($monthly_total) }}</span>
        </x-slot:actions>

        @if ($hasShipped)
            <div class="relative h-64 w-full min-w-0 sm:h-72">
                <canvas
                    data-chart="bar"
                    data-unit="kg"
                    data-labels='@json(array_column($monthly, 'label'))'
                    data-values='@json(array_map(fn ($m) => (float) $m['qty_kg'], $monthly))'
                    role="img"
                    aria-label="Grafik batang jagung terkirim per bulan, 6 bulan terakhir"
                ></canvas>
            </div>
            <table class="sr-only">
                <caption>Jagung terkirim per bulan</caption>
                <thead><tr><th scope="col">Bulan</th><th scope="col">Jumlah</th></tr></thead>
                <tbody>
                    @foreach ($monthly as $month)
                        <tr><td>{{ $month['label'] }}</td><td>{{ kg($month['qty_kg']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <x-empty-state icon="chart-column" title="Belum ada jagung yang dikirim dalam 6 bulan terakhir">
                Grafik muncul setelah pengiriman pertama ditandai berangkat.
                <x-slot:action><x-button variant="ghost" :href="route('admin.shipments.index')">Lihat pengiriman</x-button></x-slot:action>
            </x-empty-state>
        @endif
    </x-card>

    <x-card title="Pesanan terbaru" :padding="false">
        <x-slot:actions>
            <x-button variant="ghost" :href="route('admin.orders.index')">Lihat semua</x-button>
        </x-slot:actions>

        @if ($latest_orders->isEmpty())
            <x-empty-state icon="clipboard-list" title="Belum ada pesanan">
                Pesanan dari pembeli akan tampil di sini.
                <x-slot:action><x-button :href="route('admin.customers.index')" icon="users">Lihat pelanggan</x-button></x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Pesanan', 'Pelanggan', 'Tujuan', ['label' => 'Jumlah', 'align' => 'right'], 'Status', 'Bayar']">
                @foreach ($latest_orders as $order)
                    <tr>
                        <td class="font-bold whitespace-nowrap"><a href="{{ route('admin.orders.show', $order) }}" class="text-primary hover:underline">{{ $order->code }}</a></td>
                        <td>{{ $order->customer->displayName() }}</td>
                        <td>{{ $order->destination_regency }}</td>
                        <td class="text-right whitespace-nowrap">{{ kg($order->qty_kg) }}</td>
                        <td><x-chip :status="$order->status" /></td>
                        <td>
                            {{-- Only a live deal has a payment status; a cancelled order is never a receivable. --}}
                            @if ($order->status->hasDealPrice())
                                <x-chip :status="$payments->status($order)" />
                            @else
                                <span class="text-ink-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-data-table>
        @endif
    </x-card>
</x-app-layout>
