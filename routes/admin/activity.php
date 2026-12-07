<?php

use App\Http\Controllers\Admin\ActivityController;
use Illuminate\Support\Facades\Route;

// A-14 Log aktivitas: /admin/log-aktivitas, name admin.activity.index
Route::get('/log-aktivitas', [ActivityController::class, 'index'])->name('activity.index');
