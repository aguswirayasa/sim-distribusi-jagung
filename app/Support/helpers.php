<?php

/*
 * Display helpers for Indonesian formatting. Weight is stored in kg and money
 * in rupiah (see CLAUDE.md §3); these turn those raw values into the text the
 * user sees. A null value renders as an em dash.
 */

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

if (! function_exists('format_id_number')) {
    /**
     * Format a number with Indonesian separators (12.500,5), trimming
     * trailing zero decimals.
     */
    function format_id_number(int|float|string $value, int $maxPrecision = 2): string
    {
        return Number::format((float) $value, maxPrecision: $maxPrecision, locale: 'id');
    }
}

if (! function_exists('kg')) {
    /** 12500 → "12.500 kg". */
    function kg(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return format_id_number($value).' kg';
    }
}

if (! function_exists('ton')) {
    /** Takes kilograms: 12500 → "12,5 ton". */
    function ton(int|float|string|null $kilograms): string
    {
        if ($kilograms === null || $kilograms === '') {
            return '—';
        }

        return format_id_number((float) $kilograms / 1000).' ton';
    }
}

if (! function_exists('rupiah')) {
    /** 87500000 → "Rp 87.500.000"; cents are shown only when present. */
    function rupiah(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $amount = round((float) $value, 2);
        $precision = floor(abs($amount)) == abs($amount) ? 0 : 2;
        $formatted = Number::format(abs($amount), precision: $precision, locale: 'id');

        return ($amount < 0 ? '-' : '').'Rp '.$formatted;
    }
}

if (! function_exists('to_app_time')) {
    /** Parse a date (string or DateTime) into a Carbon in the app timezone. */
    function to_app_time(DateTimeInterface|string $value): CarbonInterface
    {
        return Carbon::parse($value)
            ->setTimezone(config('app.timezone'))
            ->locale('id');
    }
}

if (! function_exists('tanggal')) {
    /** "5 Des 2026". */
    function tanggal(DateTimeInterface|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return to_app_time($value)->translatedFormat('j M Y');
    }
}

if (! function_exists('waktu')) {
    /** "5 Des 2026, 06.30 WITA". */
    function waktu(DateTimeInterface|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $time = to_app_time($value);

        return $time->translatedFormat('j M Y, H.i').' '.$time->format('T');
    }
}
