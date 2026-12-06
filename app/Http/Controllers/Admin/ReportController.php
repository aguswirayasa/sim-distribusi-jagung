<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ReportExport;
use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A-10 Laporan: one period, three tabs, and the exports. The page and each
 * export render the array from a single ReportService::report() call, so
 * they always show the same numbers (BB-22).
 */
class ReportController extends Controller
{
    public const TABS = [
        'pesanan' => 'Pesanan',
        'distribusi' => 'Distribusi',
        'pembayaran' => 'Pembayaran',
    ];

    public function __construct(private ReportService $reports) {}

    public function index(Request $request): View
    {
        $period = self::period($request);
        $tab = $request->query('tab');

        return view('admin.reports.index', [
            'report' => $this->reports->report($period),
            'tab' => is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'pesanan',
            'filterInvalid' => self::periodInvalid($request, $period),
        ]);
    }

    /** The whole report (every tab) as an A4 PDF. */
    public function pdf(Request $request): Response
    {
        $report = $this->reports->report(self::period($request));

        return Pdf::loadView('pdf.report', [
            'report' => $report,
            'business' => Settings::businessProfile(),
        ])
            ->setPaper('a4')
            ->download("laporan-{$report['period']->slug()}.pdf");
    }

    /** A-11: the whole report as .xlsx, one sheet per tab. */
    public function excel(Request $request): BinaryFileResponse
    {
        $export = new ReportExport($this->reports->report(self::period($request)), Settings::businessProfile());

        return Excel::download($export, $export->fileName());
    }

    /** The period from ?periode, ?dari, ?sampai; anything invalid becomes this month. */
    public static function period(Request $request): ReportPeriod
    {
        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;

        return ReportPeriod::fromInput($value('periode'), $value('dari'), $value('sampai'));
    }

    private static function periodInvalid(Request $request, ReportPeriod $period): bool
    {
        $asked = $request->query('periode');

        return $asked !== null && (! is_string($asked) || ! array_key_exists($asked, ReportPeriod::PRESETS) || $asked !== $period->preset);
    }
}
