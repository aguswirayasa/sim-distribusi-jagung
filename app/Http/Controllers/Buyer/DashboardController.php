<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Placeholder dashboard (T0.3). Filled in by T5.5.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('buyer.dashboard');
    }
}
