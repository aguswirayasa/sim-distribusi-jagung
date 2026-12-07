{{--
    A-08 Pengiriman. Orders that are accepted but not scheduled come first;
    then the shipments by status tab and scheduled date. Cancelled shipments
    are not listed here (they show on the order's history).
--}}
<x-app-layout title="Pengiriman">
    <x-page-head title="Pengiriman" help="Jadwal truk, pengiriman di jalan, dan yang sudah sampai." />

    @if ($toSchedule->isNotEmpty())
        <x-card :padding="false" class="border-warning/30! bg-maize-soft/40!">
            <div class="flex flex-wrap items-center gap-3 px-6 pt-5 pb-4">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-maize-soft text-warning" aria-hidden="true">
                    <x-lucide-calendar-clock class="size-5" />
                </span>
                <span>
                    <span class="block text-[13px] font-bold text-ink-muted">Siap dijadwalkan</span>
                    <span class="block text-2xl font-bold tabular">{{ $toSchedule->count() }} pesanan disetujui</span>
                </span>
            </div>
            <ul class="divide-y divide-line border-t border-line bg-surface">
                @foreach ($toSchedule as $order)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-6 py-3">
                        <div class="min-w-0">
                            <a href="{{ route('admin.orders.show', $order) }}" class="font-bold text-primary hover:underline">{{ $order->code }}</a>
                            <span class="text-ink-muted">· {{ $order->customer->displayName() }}</span>
                            <p class="text-[13px] text-ink-muted tabular">
                                {{ kg($order->qty_kg) }} ke {{ $order->destination_regency }}@if ($order->requested_date) · diminta {{ tanggal($order->requested_date) }}@endif
                            </p>
                        </div>
                        <x-button icon="truck" :href="route('admin.shipments.create', ['order' => $order->id])" aria-label="Jadwalkan {{ $order->code }}">Jadwalkan</x-button>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <nav aria-label="Status pengiriman" class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
        <ul class="flex gap-2 pb-1">
            @foreach (\App\Http\Controllers\Admin\ShipmentController::TABS as $key => $label)
                <li class="shrink-0">
                    <a
                        href="{{ route('admin.shipments.index', array_filter(['status' => $key === 'aktif' ? null : $key, 'dari' => $filters['dari'] ?? null, 'sampai' => $filters['sampai'] ?? null])) }}"
                        @class([
                            'inline-flex min-h-[38px] items-center gap-2 rounded-full border px-4 text-sm font-bold whitespace-nowrap',
                            'border-primary/20 bg-primary-soft text-ink' => $tab === $key,
                            'border-line bg-surface text-ink-muted hover:bg-surface-muted hover:text-ink' => $tab !== $key,
                        ])
                        @if ($tab === $key) aria-current="page" @endif
                    >
                        {{ $label }}
                        <span class="tabular text-xs text-ink-muted">{{ $counts[$key] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <x-card :padding="false">
        <form method="GET" action="{{ route('admin.shipments.index') }}" class="flex flex-wrap items-end gap-3 px-6 pt-5 pb-4">
            @if ($tab !== 'aktif')
                <input type="hidden" name="status" value="{{ $tab }}">
            @endif
            <x-input name="dari" label="Tanggal kirim dari" type="date" :value="$filters['dari'] ?? null" class="w-full sm:w-44" />
            <x-input name="sampai" label="Sampai" type="date" :value="$filters['sampai'] ?? null" class="w-full sm:w-44" />
            <div class="flex gap-2">
                <x-button icon="funnel">Terapkan</x-button>
                @if (($filters['dari'] ?? null) || ($filters['sampai'] ?? null) || $filterInvalid)
                    <x-button variant="ghost" :href="route('admin.shipments.index', $tab === 'aktif' ? [] : ['status' => $tab])">Hapus filter</x-button>
                @endif
            </div>
        </form>

        @if ($filterInvalid)
            <x-flash type="warning" message="Sebagian filter tidak valid dan diabaikan. Periksa status dan rentang tanggal." class="mx-6 mb-4" />
        @endif

        @if ($shipments->isEmpty())
            <x-empty-state icon="truck" :title="$tab === 'aktif' ? 'Tidak ada pengiriman aktif' : 'Tidak ada pengiriman di sini'">
                Jadwalkan pesanan yang sudah disetujui dari halaman pesanannya.
                <x-slot:action><x-button :href="route('admin.orders.index', ['status' => 'disetujui'])" icon="clipboard-check">Lihat pesanan disetujui</x-button></x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Pengiriman', 'Tanggal kirim', 'Pesanan', 'Pelanggan', 'Tujuan', ['label' => 'Jumlah', 'align' => 'right'], 'Kendaraan', 'Pengemudi', 'Status']">
                @foreach ($shipments as $shipment)
                    <tr>
                        <td class="font-bold"><a href="{{ route('admin.shipments.show', $shipment) }}" class="text-primary hover:underline">{{ $shipment->code }}</a></td>
                        <td>{{ tanggal($shipment->scheduled_date) }}</td>
                        <td><a href="{{ route('admin.orders.show', $shipment->order) }}" class="hover:underline">{{ $shipment->order->code }}</a></td>
                        <td class="max-w-48 whitespace-normal! break-words max-md:max-w-none">{{ $shipment->order->customer->displayName() }}</td>
                        <td>{{ $shipment->order->destination_regency }}</td>
                        <td class="text-right">{{ kg($shipment->order->qty_kg) }}</td>
                        <td>{{ $shipment->vehicle->plate_number }}</td>
                        <td>{{ $shipment->driver->name }}</td>
                        <td><x-chip :status="$shipment->status" /></td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($shipments->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $shipments->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
