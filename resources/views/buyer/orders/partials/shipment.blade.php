{{--
    B-06 delivery tracking on the buyer's order page (T4.3): the timeline as in
    docs/preview, with the plate and the driver's name and phone. Receives
    $order. Only the current shipment is shown; a cancelled one is not.
--}}
@php($shipment = $order->shipment)
@if ($shipment && ! $shipment->isCancelled())
    @php($shipment->loadMissing(['vehicle', 'driver', 'statusLogs']))
    <x-card :title="new Illuminate\Support\HtmlString('Status pengiriman <span class=whitespace-nowrap>'.e($shipment->code).'</span>')">
        <x-slot:actions><x-chip :status="$shipment->status" /></x-slot:actions>

        <x-timeline :steps="App\Support\ShipmentTimeline::steps($shipment)" />

        <dl class="mt-5 grid gap-4 border-t border-line pt-4 sm:grid-cols-3">
            <div>
                <dt class="text-[13px] text-ink-muted">Tanggal kirim</dt>
                <dd class="font-bold">{{ tanggal($shipment->scheduled_date) }}</dd>
            </div>
            <div>
                <dt class="text-[13px] text-ink-muted">Kendaraan</dt>
                <dd class="font-bold tabular">{{ $shipment->vehicle->plate_number }}</dd>
                <dd class="text-[13px] text-ink-muted">{{ $shipment->vehicle->type }}</dd>
            </div>
            <div>
                <dt class="text-[13px] text-ink-muted">Pengemudi</dt>
                <dd class="font-bold">{{ $shipment->driver->name }}</dd>
                <dd class="text-[13px] tabular"><a href="tel:{{ $shipment->driver->phone }}" class="text-primary hover:underline">{{ $shipment->driver->phone }}</a></dd>
            </div>
        </dl>
    </x-card>
@endif
