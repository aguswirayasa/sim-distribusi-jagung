<?php

use App\Http\Controllers\Buyer\OrderController;
use Illuminate\Support\Facades\Route;

// B-03, B-04, B-09 Pesanan saya: /pembeli/pesanan, names buyer.orders.*
Route::controller(OrderController::class)->prefix('pesanan')->name('orders.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{order}', 'show')->name('show');
    Route::post('/{order}/batal', 'cancel')->name('cancel');
});
