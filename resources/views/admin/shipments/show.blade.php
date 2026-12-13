{{--
    A-08 shipment detail: the timeline, the status history, the load and the
    fleet. The one primary button moves the shipment one step forward behind a
    confirm modal; it posts the status it expects to reach (`to`), so a double
    click cannot move it twice.
--}}
@use('App\Enums\ShipmentStatus')
@php
    $status = $shipment->status;
    $order = $shipment->order;
    $cancelled = $shipment->isCancelled();
    $next = $cancelled ? null : $status->next();
    $nextAction = match ($next) {
        ShipmentStatus::DalamPengiriman => ['label' => 'Catat berangkat', 'icon' => 'truck', 'title' => 'Catat berangkat?', 'confirm' => 'Ya, catat berangkat'],
        ShipmentStatus::Selesai => ['label' => 'Catat diterima', 'icon' => 'package-check', 'title' => 'Catat sudah diterima?', 'confirm' => 'Ya, catat diterima'],
        default => null,
    };
@endphp
<x-app-layout :title="'Pengiriman '.$shipment->code">
    <x-page-head :title="$shipment->code" :help="'Pesanan '.$order->code.' · '.$order->customer->displayName()">
        <div class="flex flex-wrap items-center gap-2">
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.shipments.index')" class="-ml-2.5">Pengiriman</x-button>
            @if ($cancelled)
                <x-chip label="Dibatalkan" chip="danger" />
            @else
                <x-chip :status="$status" />
            @endif
        </div>
        @unless ($cancelled)
            <x-slot:actions>
                @if (Route::has('admin.shipments.pdf'))
                    <x-button icon="file-down" :href="route('admin.shipments.pdf', $shipment)">Surat jalan</x-button>
                @endif
                @if ($status === ShipmentStatus::Dijadwalkan)
                    <x-button icon="calendar-sync" :href="route('admin.shipments.edit', $shipment)">Ubah jadwal</x-button>
                @endif
                @if ($nextAction)
                    <x-button variant="primary" type="button" :icon="$nextAction['icon']" x-data x-on:click="$dispatch('open-modal', 'next-status')">{{ $nextAction['label'] }}</x-button>
                @endif
            </x-slot:actions>
        @endunless
    </x-page-head>

    @if ($cancelled)
        <x-flash type="warning" :message="'Pengiriman ini dibatalkan pada '.waktu($shipment->cancelled_at).($replacement ? ' dan diganti '.$replacement->code.'.' : ' karena pesanannya dibatalkan.')" />
        @if ($replacement)
            <p><a href="{{ route('admin.shipments.show', $replacement->id) }}" class="font-bold text-primary hover:underline">Buka {{ $replacement->code }}</a></p>
        @endif
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-card :title="new Illuminate\Support\HtmlString('Status pengiriman <span class=whitespace-nowrap>'.e($shipment->code).'</span>')">
                <x-timeline :steps="App\Support\ShipmentTimeline::steps($shipment)" />
                @if ($shipment->stockMovement)
                    <p class="mt-4 text-[13px] text-ink-muted tabular">Stok keluar {{ kg($shipment->stockMovement->qty_kg) }} dicatat {{ tanggal($shipment->stockMovement->moved_at) }}.</p>
                @endif
            </x-card>

            <x-card title="Riwayat status" :padding="false">
                <x-data-table :headers="['Waktu', 'Status', 'Oleh', 'Catatan']">
                    @foreach ($shipment->statusLogs as $log)
                        <tr>
                            <td>{{ waktu($log->changed_at) }}</td>
                            <td><x-chip :status="$log->status" /></td>
                            <td>{{ $log->changedBy?->name ?? '—' }}</td>
                            <td class="max-w-xs whitespace-normal! break-words">{{ $log->note ?: '—' }}</td>
                        </tr>
                    @endforeach
                </x-data-table>
            </x-card>
        </div>

        <div class="min-w-0 space-y-6">
            <x-card title="Muatan">
                <dl class="space-y-3">
                    <div><dt class="text-[13px] text-ink-muted">Pesanan</dt><dd><a href="{{ route('admin.orders.show', $order) }}" class="font-bold text-primary hover:underline">{{ $order->code }}</a></dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Jumlah</dt><dd class="text-lg font-bold tabular">{{ kg($order->qty_kg) }} <span class="text-sm font-normal text-ink-muted">({{ ton($order->qty_kg) }})</span></dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Pelanggan</dt><dd class="font-bold">{{ $order->customer->displayName() }}</dd><dd class="text-[13px] tabular"><a href="tel:{{ $order->customer->phone }}" class="text-primary hover:underline">{{ $order->customer->phone }}</a></dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Tujuan</dt><dd>{{ $order->destination_regency }}</dd><dd class="break-words whitespace-pre-line text-ink-muted">{{ $order->destination_address }}</dd></div>
                </dl>
            </x-card>

            <x-card title="Armada">
                <dl class="space-y-3">
                    <div><dt class="text-[13px] text-ink-muted">Tanggal kirim</dt><dd class="font-bold">{{ tanggal($shipment->scheduled_date) }}</dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Kendaraan</dt><dd class="font-bold tabular">{{ $shipment->vehicle->plate_number }}</dd><dd class="text-[13px] text-ink-muted tabular">{{ $shipment->vehicle->type }} · kapasitas {{ kg($shipment->vehicle->capacity_kg) }}</dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Pengemudi</dt><dd class="font-bold">{{ $shipment->driver->name }}</dd><dd class="text-[13px] tabular"><a href="tel:{{ $shipment->driver->phone }}" class="text-primary hover:underline">{{ $shipment->driver->phone }}</a></dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Catatan</dt><dd class="break-words whitespace-pre-line">{{ $shipment->notes ?: '—' }}</dd></div>
                    <div><dt class="text-[13px] text-ink-muted">Dijadwalkan oleh</dt><dd>{{ $shipment->scheduler?->name ?? '—' }}</dd></div>
                </dl>
            </x-card>
        </div>
    </div>

    @if ($nextAction)
        <x-modal name="next-status" :title="$nextAction['title']" max-width="md" focusable>
            <p class="mb-4">
                @if ($next === ShipmentStatus::DalamPengiriman)
                    {{ $shipment->code }} berangkat dengan {{ $shipment->vehicle->plate_number }} ({{ $shipment->driver->name }}). Stok keluar {{ kg($order->qty_kg) }} dicatat dan pesanan {{ $order->code }} menjadi "Dalam pengiriman".
                @else
                    Muatan {{ kg($order->qty_kg) }} sudah diterima {{ $order->customer->displayName() }}. Pengiriman dan pesanan {{ $order->code }} menjadi "Selesai".
                @endif
                Pembeli diberi tahu. Langkah ini tidak dapat diurungkan.
            </p>
            <form id="next-status-form" method="POST" action="{{ route('admin.shipments.status.update', $shipment) }}" class="text-ink">
                @csrf
                <input type="hidden" name="to" value="{{ $next->value }}">
                <x-textarea name="note" label="Catatan (opsional)" rows="2" :placeholder="$next === ShipmentStatus::DalamPengiriman ? 'mis. berangkat pukul 05.30' : 'mis. diterima oleh Pak Made'" />
            </form>
            <x-slot:footer>
                <x-button type="button" x-on:click="$dispatch('close')">Kembali</x-button>
                <x-button variant="primary" form="next-status-form">{{ $nextAction['confirm'] }}</x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</x-app-layout>
