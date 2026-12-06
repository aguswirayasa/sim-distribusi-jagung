<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// T3.6: expire price offers past valid_until (Q4). Needs `schedule:run` in cron.
Schedule::command('offers:expire')->hourly()->withoutOverlapping();
