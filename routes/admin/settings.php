<?php

use App\Http\Controllers\Admin\SettingController;
use Illuminate\Support\Facades\Route;

// A-13 Pengaturan: /admin/pengaturan, names admin.settings.*
Route::get('/pengaturan', [SettingController::class, 'index'])->name('settings.index');
Route::put('/pengaturan', [SettingController::class, 'update'])->name('settings.update');
