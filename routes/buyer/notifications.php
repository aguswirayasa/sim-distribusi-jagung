<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

// B-08 Notifikasi: /pembeli/notifikasi, names buyer.notifications.*
Route::controller(NotificationController::class)->prefix('notifikasi')->name('notifications.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/baca-semua', 'readAll')->name('read-all');
    Route::post('/{notification}/baca', 'read')->name('read');
});
