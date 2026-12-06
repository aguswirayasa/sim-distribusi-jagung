<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\View\View;

/**
 * A-01 admin dashboard (DESIGN §4): available stock, what needs action,
 * receivables, kg per month and the latest orders. Every figure comes from
 * ReportService::adminDashboard().
 */
class DashboardController extends Controller
{
    public function __invoke(ReportService $reports): View
    {
        return view('admin.dashboard', $reports->adminDashboard());
    }
}
