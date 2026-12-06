<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** A-12: the A4 delivery note (surat jalan) for one shipment, as a PDF download. */
class ShipmentPdfController extends Controller
{
    public function __invoke(Shipment $shipment): Response|RedirectResponse
    {
        if ($shipment->isCancelled()) {
            return redirect()->route('admin.shipments.show', $shipment)
                ->with('error', "Pengiriman {$shipment->code} sudah dibatalkan; surat jalannya tidak berlaku.");
        }

        $shipment->load(['order.customer', 'vehicle', 'driver', 'scheduler:id,name']);

        return Pdf::loadView('pdf.surat-jalan', [
            'shipment' => $shipment,
            'order' => $shipment->order,
            'business' => Settings::businessProfile(),
        ])
            ->setPaper('a4')
            ->download("surat-jalan-{$shipment->code}.pdf");
    }
}
