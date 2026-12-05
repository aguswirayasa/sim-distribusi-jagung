<?php

use App\Http\Controllers\Admin\VehicleController;
use Illuminate\Support\Facades\Route;

// A-06 Kendaraan: /admin/kendaraan, names admin.vehicles.*
Route::controller(VehicleController::class)->prefix('kendaraan')->name('vehicles.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{vehicle}/ubah', 'edit')->name('edit');
    Route::put('/{vehicle}', 'update')->name('update');
    Route::delete('/{vehicle}', 'destroy')->name('destroy');
});
