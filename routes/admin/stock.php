<?php

use App\Http\Controllers\Admin\StockController;
use Illuminate\Support\Facades\Route;

// A-03 Persediaan: /admin/persediaan, names admin.stock.*
Route::controller(StockController::class)->prefix('persediaan')->name('stock.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/masuk', 'storeIn')->name('in.store');
    Route::post('/penyesuaian', 'storeAdjustment')->name('adjustments.store');
});
