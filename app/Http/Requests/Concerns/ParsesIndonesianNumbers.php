<?php

namespace App\Http\Requests\Concerns;

/**
 * Numbers as people type them in Indonesian: dots group thousands and a
 * comma is the decimal mark. "8.000" → "8000", "1.250.500,5" → "1250500.5",
 * "Rp 5.600" → "5600". A plain "8000", "8000,5" or "8000.5" keeps its value.
 * Anything else is left for the validation rules to refuse.
 */
trait ParsesIndonesianNumbers
{
    protected static function parseIndonesianNumber(string $value, bool $stripRupiah = false): string
    {
        $value = trim($value);

        if ($stripRupiah) {
            $value = preg_replace('/^Rp\.?\s*/i', '', $value);
        }

        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $value)) {
            return str_replace(['.', ','], ['', '.'], $value);
        }

        return str_replace(',', '.', $value);
    }

    /** Normalise the named inputs in place, before validation. */
    protected function mergeIndonesianNumbers(array $fields, bool $stripRupiah = false): void
    {
        foreach ($fields as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => self::parseIndonesianNumber($this->input($field), $stripRupiah)]);
            }
        }
    }
}
