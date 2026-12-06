<?php

use App\Http\Controllers\Admin\DriverController;
use Illuminate\Support\Facades\Route;

// A-07 Pengemudi: /admin/pengemudi, names admin.drivers.*
Route::controller(DriverController::class)->prefix('pengemudi')->name('drivers.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{driver}/ubah', 'edit')->name('edit');
    Route::put('/{driver}', 'update')->name('update');
    Route::delete('/{driver}', 'destroy')->name('destroy');
});
