<?php

use App\Http\Controllers\Buyer\OfferResponseController;
use Illuminate\Support\Facades\Route;

// B-05 respond to a price offer: names buyer.offers.accept / buyer.offers.reject
Route::controller(OfferResponseController::class)->prefix('penawaran/{offer}')->name('offers.')->group(function () {
    Route::post('/setujui', 'accept')->name('accept');
    Route::post('/tolak', 'reject')->name('reject');
});
