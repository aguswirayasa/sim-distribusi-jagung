<?php

use App\Http\Controllers\Admin\ReportController;
use Illuminate\Support\Facades\Route;

// A-10 Laporan: /admin/laporan, names admin.reports.*
// Every route takes the same period query: ?periode=bulan-ini|bulan-lalu|kustom&dari=Y-m-d&sampai=Y-m-d
Route::controller(ReportController::class)->prefix('laporan')->name('reports.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/pdf', 'pdf')->name('pdf');
    Route::get('/excel', 'excel')->name('excel');
});
