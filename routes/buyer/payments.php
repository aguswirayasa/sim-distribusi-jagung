<?php

use App\Http\Controllers\Buyer\PaymentProofController;
use Illuminate\Support\Facades\Route;

// B-07: a buyer opens the transfer proof of a payment on their own order: /pembeli/pembayaran/{payment}/bukti
Route::get('/pembayaran/{payment}/bukti', PaymentProofController::class)->name('payments.proof');
