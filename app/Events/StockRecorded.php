<?php

namespace App\Events;

use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Stock bought from farmers was recorded (A-03, BB-12). Logged in the activity log (A-14). */
class StockRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly StockMovement $movement, public readonly User $by) {}
}
