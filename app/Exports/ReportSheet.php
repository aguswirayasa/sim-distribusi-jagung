<?php

namespace App\Exports;

use DateTimeInterface;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * One tab of the report as a worksheet (A-11). Subclasses call line() and
 * table() in build(); every figure is taken from the ReportService array
 * the controller passed in, never recomputed.
 *
 * Cells: kg and rupiah go in as numbers with a number format, dates as
 * Excel dates, and every string stays a string (so a reference such as
 * "000123" keeps its zeros).
 */
abstract class ReportSheet implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithEvents, WithStrictNullComparison, WithTitle
{
    public const KG = '#,##0.00';

    public const RUPIAH = '#,##0.00';

    public const COUNT = '#,##0';

    public const DATE = 'dd/mm/yyyy';

    /** @var list<list<mixed>> */
    private array $rows = [];

    /** @var array<string, string> cell => number format */
    private array $formats = [];

    /** @var array<int, string> row number => 'title'|'heading'|'total' */
    private array $styles = [];

    /**
     * @param  array<string, mixed>  $report  ReportService::report()
     * @param  array<string, string>  $business  Settings::businessProfile()
     */
    public function __construct(protected array $report, protected array $business)
    {
        $this->line([$this->heading().' · '.($business['name'] ?: 'UD Prasetya')], 'title');
        $this->line(['Periode', $report['period']->label().' ('.$report['period']->days().' hari, WITA)']);
        $this->line(['Dicetak', waktu($report['generated_at'])]);
        $this->line([]);
        $this->build();
    }

    /** The sheet's first line, e.g. "Laporan pesanan". */
    abstract protected function heading(): string;

    abstract protected function build(): void;

    public function array(): array
    {
        return $this->rows;
    }

    /**
     * A row. Typed cells are [value, format]: ['7500.00', self::KG].
     *
     * @param  list<mixed>  $cells
     */
    protected function line(array $cells, ?string $style = null): void
    {
        $row = count($this->rows) + 1;
        $values = [];

        foreach (array_values($cells) as $i => $cell) {
            [$value, $format] = is_array($cell) ? $cell : [$cell, null];

            if ($format !== null && $value !== null) {
                $this->formats[Coordinate::stringFromColumnIndex($i + 1).$row] = $format;
                $value = match (true) {
                    $value instanceof DateTimeInterface => ExcelDate::PHPToExcel(to_app_time($value)->startOfDay()),
                    $format === self::COUNT => (int) $value,
                    default => (float) $value, // a 2-decimal string; Excel stores numbers as doubles anyway
                };
            }

            $values[] = $value;
        }

        // An empty array would be dropped by the writer and shift every later row.
        $this->rows[] = $values === [] ? [null] : $values;

        if ($style !== null) {
            $this->styles[$row] = $style;
        }
    }

    /**
     * A titled table with a heading row, its rows and an optional total row.
     *
     * @param  list<string>  $headings
     * @param  iterable<list<mixed>>  $rows
     * @param  list<mixed>|null  $total
     */
    protected function table(string $title, array $headings, iterable $rows, ?array $total = null, string $empty = 'Tidak ada data dalam periode ini.'): void
    {
        $this->line([$title], 'heading');
        $this->line($headings, 'columns');

        $any = false;
        foreach ($rows as $row) {
            $this->line($row);
            $any = true;
        }

        if (! $any) {
            $this->line([$empty]);
        }

        if ($total !== null) {
            $this->line($total, 'total');
        }

        $this->line([]);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->getDelegate();

                foreach ($this->formats as $cell => $format) {
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);
                }

                foreach ($this->styles as $row => $style) {
                    $range = "A{$row}:".$sheet->getHighestColumn().$row;
                    match ($style) {
                        'title' => $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(14),
                        'heading' => $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(12),
                        'columns' => $sheet->getStyle($range)->applyFromArray([
                            'font' => ['bold' => true],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F4EE']], // surface-muted
                        ]),
                        'total' => $sheet->getStyle($range)->getFont()->setBold(true),
                        default => null,
                    };
                }
            },
        ];
    }

    /** WithCustomValueBinder: numbers stay numbers; every string stays a string. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        match (true) {
            $value === null => $cell->setValueExplicit(null, DataType::TYPE_NULL),
            is_int($value), is_float($value) => $cell->setValueExplicit($value, DataType::TYPE_NUMERIC),
            default => $cell->setValueExplicit((string) $value, DataType::TYPE_STRING),
        };

        return true;
    }
}
