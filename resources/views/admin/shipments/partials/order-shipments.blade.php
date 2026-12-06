{{--
    The shipments of one order, on the admin order page (A-04): the current
    one and any cancelled by a reschedule or an order cancel. Receives $order.
--}}
@php($history = $order->shipments()->with(['vehicle:id,plate_number', 'driver:id,name'])->get())
@if ($history->isNotEmpty())
    <x-card title="Pengiriman" :padding="false">
        <x-data-table :headers="['Pengiriman', 'Tanggal kirim', 'Kendaraan', 'Pengemudi', 'Status']">
            @foreach ($history as $shipment)
                <tr>
                    <td class="font-bold"><a href="{{ route('admin.shipments.show', $shipment) }}" class="text-primary hover:underline">{{ $shipment->code }}</a></td>
                    <td>{{ tanggal($shipment->scheduled_date) }}</td>
                    <td>{{ $shipment->vehicle->plate_number }}</td>
                    <td>{{ $shipment->driver->name }}</td>
                    <td>
                        @if ($shipment->isCancelled())
                            <x-chip label="Dibatalkan" chip="danger" />
                        @else
                            <x-chip :status="$shipment->status" />
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endif
