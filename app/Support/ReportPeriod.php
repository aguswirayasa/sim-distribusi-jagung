<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * A report period (A-10): two calendar days in the app timezone
 * (Asia/Makassar), both inclusive.
 *
 *   ReportPeriod::fromInput('bulan-ini');                          // 1st..last day of this month
 *   ReportPeriod::fromInput('bulan-lalu');
 *   ReportPeriod::fromInput('kustom', '2026-12-01', '2026-12-15');
 *
 * Date columns compare with whereDate(from/to); timestamp columns with
 * `>= startsAt()` and `< endsBefore()`, so the last day counts until 24.00.
 */
final class ReportPeriod
{
    public const THIS_MONTH = 'bulan-ini';

    public const LAST_MONTH = 'bulan-lalu';

    public const CUSTOM = 'kustom';

    public const PRESETS = [
        self::THIS_MONTH => 'Bulan ini',
        self::LAST_MONTH => 'Bulan lalu',
        self::CUSTOM => 'Pilih tanggal',
    ];

    /** A custom period may span at most this many days. */
    public const MAX_DAYS = 366;

    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $preset,
    ) {}

    /**
     * Build a period from the filter values. Anything missing or invalid
     * falls back to this month; a reversed custom range is swapped.
     */
    public static function fromInput(?string $preset = null, ?string $from = null, ?string $to = null): self
    {
        $today = self::today();

        return match ($preset) {
            self::LAST_MONTH => new self($today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay(), self::LAST_MONTH),
            self::CUSTOM => self::custom($from, $to) ?? self::thisMonth(),
            default => self::thisMonth(),
        };
    }

    public static function between(DateTimeInterface|string $from, DateTimeInterface|string $to): self
    {
        return self::custom(self::day($from)->toDateString(), self::day($to)->toDateString()) ?? self::thisMonth();
    }

    public static function thisMonth(): self
    {
        $today = self::today();

        return new self($today->startOfMonth(), $today->endOfMonth()->startOfDay(), self::THIS_MONTH);
    }

    /** First instant of the period, for timestamp columns (>=). */
    public function startsAt(): CarbonImmutable
    {
        return $this->from;
    }

    /** First instant after the period, for timestamp columns (<). */
    public function endsBefore(): CarbonImmutable
    {
        return $this->to->addDay();
    }

    public function contains(DateTimeInterface|string $date): bool
    {
        $day = self::day($date);

        return $day->gte($this->from) && $day->lte($this->to);
    }

    /** Every month the period touches, oldest first, as "Y-m". @return list<string> */
    public function months(): array
    {
        $months = [];
        for ($m = $this->from->startOfMonth(); $m->lte($this->to); $m = $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        return $months;
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /** "1 Des 2026 – 31 Des 2026". */
    public function label(): string
    {
        return $this->from->equalTo($this->to)
            ? tanggal($this->from)
            : tanggal($this->from).' – '.tanggal($this->to);
    }

    /** For file names: "2026-12-01_2026-12-31". */
    public function slug(): string
    {
        return $this->from->toDateString().'_'.$this->to->toDateString();
    }

    /** Query string that rebuilds this period, for links and export URLs. @return array<string, string> */
    public function query(): array
    {
        return $this->preset === self::CUSTOM
            ? ['periode' => self::CUSTOM, 'dari' => $this->from->toDateString(), 'sampai' => $this->to->toDateString()]
            : ['periode' => $this->preset];
    }

    /** "Des 2026" for a "Y-m" month key. */
    public static function monthLabel(string $month): string
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month, config('app.timezone'))->locale('id')->translatedFormat('M Y');
    }

    private static function custom(?string $from, ?string $to): ?self
    {
        $from = self::parse($from);
        $to = self::parse($to);

        if ($from === null || $to === null) {
            return null;
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            return null;
        }

        return new self($from, $to, self::CUSTOM);
    }

    private static function parse(?string $date): ?CarbonImmutable
    {
        if ($date === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, config('app.timezone'));

        return $parsed && $parsed->toDateString() === $date ? $parsed : null;
    }

    private static function day(DateTimeInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse(to_app_time($date)->toDateString(), config('app.timezone'))->startOfDay();
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::instance(Carbon::now(config('app.timezone')))->startOfDay();
    }
}
