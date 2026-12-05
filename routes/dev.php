<?php

use Illuminate\Support\Facades\Route;

/*
| Loaded by routes/web.php only when APP_ENV=local.
*/

Route::view('/_components', 'dev.components')->middleware('auth')->name('dev.components');
