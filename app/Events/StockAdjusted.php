<?php

namespace App\Events;

use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A signed stock correction (shrinkage, recount) was recorded (A-03). Logged in the activity log (A-14). */
class StockAdjusted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly StockMovement $movement, public readonly User $by) {}
}
