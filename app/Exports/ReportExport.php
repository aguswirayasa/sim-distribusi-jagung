<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * A-11: the report as an .xlsx, one sheet per tab of the report page
 * (Pesanan, Distribusi, Pembayaran), all from one ReportService::report()
 * array, the same one the page and the PDF render (BB-22).
 */
class ReportExport implements Export, WithMultipleSheets
{
    /**
     * @param  array<string, mixed>  $report  ReportService::report()
     * @param  array<string, string>  $business  Settings::businessProfile()
     */
    public function __construct(private array $report, private array $business) {}

    public function sheets(): array
    {
        return [
            new OrdersSheet($this->report, $this->business),
            new DistributionSheet($this->report, $this->business),
            new PaymentsSheet($this->report, $this->business),
        ];
    }

    public function fileName(): string
    {
        return "laporan-{$this->report['period']->slug()}.xlsx";
    }
}
