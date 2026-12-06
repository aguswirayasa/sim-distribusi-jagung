<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Buyer dashboard (DESIGN §4): offers waiting for a response first, then
 * active deliveries, the balance with the bank accounts, and "Buat
 * pesanan". Scoped to the signed-in buyer's customer in ReportService.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, ReportService $reports): View
    {
        return view('buyer.dashboard', $reports->buyerDashboard($request->user()->customer));
    }
}
