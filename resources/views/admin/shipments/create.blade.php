{{--
    A-08 schedule form, also used to reschedule ($shipment set). The selects
    list only vehicles and drivers that are free (R4); a vehicle too small for
    the order is shown but disabled. ShipmentService re-checks everything.
--}}
@php
    $rescheduling = $shipment !== null;
    $selectedVehicle = (string) old('vehicle_id', $shipment?->vehicle_id ?? ($fits->count() === 1 ? $fits->first()->id : ''));
    $selectedDriver = (string) old('driver_id', $shipment?->driver_id ?? ($drivers->count() === 1 ? $drivers->first()->id : ''));
@endphp
<x-app-layout :title="$rescheduling ? 'Ubah jadwal '.$shipment->code : 'Jadwalkan '.$order->code">
    <x-page-head
        :title="$rescheduling ? 'Ubah jadwal pengiriman' : 'Jadwalkan pengiriman'"
        :help="$rescheduling ? 'Pilih kendaraan, pengemudi atau tanggal baru untuk '.$shipment->code.'.' : 'Pilih kendaraan, pengemudi dan tanggal kirim untuk pesanan '.$order->code.'.'"
    >
        <x-button variant="ghost" icon="arrow-left" :href="$rescheduling ? route('admin.shipments.show', $shipment) : route('admin.orders.show', $order)" class="-ml-2.5">
            {{ $rescheduling ? $shipment->code : $order->code }}
        </x-button>
    </x-page-head>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <x-card :title="$rescheduling ? 'Jadwal baru' : 'Jadwal'" class="lg:col-span-2">
            @if ($rescheduling)
                <x-flash type="info" class="mb-4" :message="'Jadwal '.$shipment->code.' dibatalkan dan diganti nomor pengiriman baru. Surat jalan '.$shipment->code.' yang sudah dicetak tidak berlaku lagi.'" />
            @endif

            @if ($fits->isEmpty() || $drivers->isEmpty())
                <x-flash type="warning" class="mb-4" :message="$fits->isEmpty()
                    ? 'Tidak ada kendaraan bebas yang muat '.kg($order->qty_kg).'. Tunggu pengiriman lain selesai, atau aktifkan kendaraan lain.'
                    : 'Tidak ada pengemudi yang bebas. Tunggu pengiriman lain selesai, atau aktifkan pengemudi lain.'" />
            @endif

            <form method="POST" action="{{ $rescheduling ? route('admin.shipments.update', $shipment) : route('admin.shipments.store') }}" class="grid gap-4 md:grid-cols-2">
                @csrf
                @if ($rescheduling)
                    @method('PUT')
                @else
                    <input type="hidden" name="order_id" value="{{ $order->id }}">
                @endif

                <x-select name="vehicle_id" label="Kendaraan" placeholder="Pilih kendaraan" :help="'Hanya kendaraan aktif yang tidak sedang mengirim. Muatan '.kg($order->qty_kg).'.'" class="md:col-span-2" required>
                    @foreach ($vehicles as $vehicle)
                        @php($tooSmall = bccomp((string) $order->qty_kg, (string) $vehicle->capacity_kg, 2) > 0)
                        <option value="{{ $vehicle->id }}" @selected($selectedVehicle === (string) $vehicle->id) @disabled($tooSmall)>
                            {{ $vehicle->plate_number }} · {{ $vehicle->type }} · kapasitas {{ kg($vehicle->capacity_kg) }}{{ $tooSmall ? ' (tidak muat)' : '' }}
                        </option>
                    @endforeach
                </x-select>

                <x-select name="driver_id" label="Pengemudi" placeholder="Pilih pengemudi" help="Hanya pengemudi aktif yang tidak sedang bertugas." required>
                    @foreach ($drivers as $driver)
                        <option value="{{ $driver->id }}" @selected($selectedDriver === (string) $driver->id)>{{ $driver->name }} · {{ $driver->phone }}</option>
                    @endforeach
                </x-select>

                <x-input name="scheduled_date" label="Tanggal kirim" type="date" :value="$defaultDate" :min="today()->toDateString()" required />

                <x-textarea name="notes" label="Catatan untuk pengemudi" rows="2" placeholder="mis. bongkar di gudang belakang" :value="$shipment?->notes" class="md:col-span-2" />

                <div class="flex flex-wrap justify-end gap-2 md:col-span-2">
                    <x-button variant="ghost" :href="$rescheduling ? route('admin.shipments.show', $shipment) : route('admin.orders.show', $order)">Batal</x-button>
                    <x-button variant="primary" icon="truck">{{ $rescheduling ? 'Simpan jadwal baru' : 'Jadwalkan pengiriman' }}</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Pesanan" class="min-w-0">
            <dl class="space-y-3">
                <div><dt class="text-[13px] text-ink-muted">Nomor</dt><dd><a href="{{ route('admin.orders.show', $order) }}" class="font-bold text-primary hover:underline">{{ $order->code }}</a></dd></div>
                <div><dt class="text-[13px] text-ink-muted">Pelanggan</dt><dd class="font-bold">{{ $order->customer->displayName() }}</dd><dd class="text-[13px] text-ink-muted tabular">{{ $order->customer->phone }}</dd></div>
                <div><dt class="text-[13px] text-ink-muted">Muatan</dt><dd class="text-lg font-bold tabular">{{ kg($order->qty_kg) }} <span class="text-sm font-normal text-ink-muted">({{ ton($order->qty_kg) }})</span></dd></div>
                <div><dt class="text-[13px] text-ink-muted">Tujuan</dt><dd>{{ $order->destination_regency }}</dd><dd class="break-words whitespace-pre-line text-ink-muted">{{ $order->destination_address }}</dd></div>
                <div><dt class="text-[13px] text-ink-muted">Tanggal kirim yang diminta</dt><dd>{{ tanggal($order->requested_date) }}</dd></div>
            </dl>
        </x-card>
    </div>
</x-app-layout>
