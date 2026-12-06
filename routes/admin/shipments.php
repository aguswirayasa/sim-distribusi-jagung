<?php

use App\Http\Controllers\Admin\ShipmentController;
use App\Http\Controllers\Admin\ShipmentStatusController;
use Illuminate\Support\Facades\Route;

// A-08 Pengiriman: /admin/pengiriman, names admin.shipments.*
// The order page links to admin.shipments.create with ?order={id}.
Route::prefix('pengiriman')->name('shipments.')->group(function () {
    Route::controller(ShipmentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/jadwalkan', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{shipment}', 'show')->name('show');
        Route::get('/{shipment}/ubah', 'edit')->name('edit');
        Route::put('/{shipment}', 'update')->name('update');
    });

    Route::post('/{shipment}/status', [ShipmentStatusController::class, 'update'])->name('status.update');
});
