<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ShipmentStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShipmentStatusRequest;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Http\RedirectResponse;

/**
 * The "next status" button (A-08): Dijadwalkan → Dalam pengiriman (R5, the
 * stock goes out) → Selesai. A skip, a step back or a cancelled shipment is
 * refused by ShipmentService and flashed (BB-17), never a 500.
 */
class ShipmentStatusController extends Controller
{
    public function update(ShipmentStatusRequest $request, Shipment $shipment, ShipmentService $shipments): RedirectResponse
    {
        $to = $request->target();

        try {
            $shipments->advance($shipment, $to, $request->user(), $request->validated('note'));
        } catch (DomainRuleException $e) {
            return redirect()->route('admin.shipments.show', $shipment)->with('error', $e->getMessage());
        }

        $order = $shipment->order;

        return redirect()->route('admin.shipments.show', $shipment)->with('success', $to === ShipmentStatus::DalamPengiriman
            ? "Pengiriman {$shipment->code} berangkat. Stok keluar ".kg($order->qty_kg).' dicatat.'
            : "Pengiriman {$shipment->code} selesai. Pesanan {$order->code} selesai.");
    }
}
