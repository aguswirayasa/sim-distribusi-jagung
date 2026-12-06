<?php

use App\Http\Controllers\Admin\CustomerController;
use Illuminate\Support\Facades\Route;

// A-02 Pelanggan: /admin/pelanggan, names admin.customers.*
Route::controller(CustomerController::class)->prefix('pelanggan')->name('customers.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{customer}', 'show')->name('show');
    Route::get('/{customer}/ubah', 'edit')->name('edit');
    Route::put('/{customer}', 'update')->name('update');
    Route::delete('/{customer}', 'destroy')->name('destroy');
});
