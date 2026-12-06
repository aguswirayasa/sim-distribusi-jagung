<?php

use App\Http\Controllers\Admin\PaymentController;
use Illuminate\Support\Facades\Route;

// A-09 Pembayaran: /admin/pembayaran, names admin.payments.*
Route::controller(PaymentController::class)->prefix('pembayaran')->name('payments.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::delete('/{payment}', 'destroy')->name('destroy');
    Route::get('/{payment}/bukti', 'proof')->name('proof');
});
