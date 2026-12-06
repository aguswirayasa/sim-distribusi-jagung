<?php

use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PriceOfferController;
use Illuminate\Support\Facades\Route;

// A-04 Pesanan and A-05 Penawaran harga: /admin/pesanan, names admin.orders.*
Route::prefix('pesanan')->name('orders.')->group(function () {
    Route::get('/', [OrderController::class, 'index'])->name('index');
    Route::get('/{order}', [OrderController::class, 'show'])->name('show');
    Route::post('/{order}/batal', [OrderController::class, 'cancel'])->name('cancel');
    Route::post('/{order}/penawaran', [PriceOfferController::class, 'store'])->name('offers.store');
});
