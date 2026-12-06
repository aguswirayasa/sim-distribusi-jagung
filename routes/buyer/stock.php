<?php

use App\Http\Controllers\Buyer\StockController;
use Illuminate\Support\Facades\Route;

// B-02 Stok tersedia: /pembeli/stok, name buyer.stock.index
Route::get('/stok', StockController::class)->name('stock.index');
