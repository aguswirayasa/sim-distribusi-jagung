<?php

use App\Http\Controllers\Admin\ShipmentPdfController;
use Illuminate\Support\Facades\Route;

// A-12 Surat jalan: GET /admin/pengiriman/{shipment}/surat-jalan, name admin.shipments.pdf
Route::get('/pengiriman/{shipment}/surat-jalan', ShipmentPdfController::class)->name('shipments.pdf');
