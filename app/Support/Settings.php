<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Container\Attributes\Singleton;

/**
 * Application settings (A-13) stored as JSON in the `settings` table, with
 * typed defaults for every known key:
 *
 *   Settings::get('offer_valid_days');            // 2
 *   Settings::get('business_profile.name');       // "UD Prasetya" (dot path into an array)
 *   Settings::set('regencies', ['Bangli', 'Tabanan']);
 *   Settings::regencies();                        // typed shortcut
 *
 * A stored value is coerced to the type of its default, so a form that posts
 * "3" still reads back as int 3. Associative defaults (business_profile) are
 * merged with the stored array, so a new sub-key gets its default; list
 * defaults (regencies, bank_accounts) are replaced as a whole.
 *
 * Values are read once per request (one instance per container).
 */
#[Singleton]
class Settings
{
    public const DEFAULTS = [
        'business_profile' => [
            'name' => 'UD Prasetya',
            'owner' => 'I Putu Renti Yasa',
            'address' => 'Desa Menini, Kec. Rhee, Kab. Sumbawa, NTB',
            'phone' => '',
            'email' => '',
        ],
        // Each: ['bank' => 'BRI', 'account_number' => '…', 'account_name' => '…'].
        'bank_accounts' => [],
        'regencies' => ['Bangli', 'Karangasem', 'Tabanan'],
        // Below this available kg the stock shows "Stok menipis".
        'low_stock_kg' => '5000.00',
        // Q4: an offer is valid for this many days.
        'offer_valid_days' => 2,
    ];

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        return app(self::class)->read($key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        app(self::class)->write([$key => $value]);
    }

    /** @param  array<string, mixed>  $values */
    public static function setMany(array $values): void
    {
        app(self::class)->write($values);
    }

    /**
     * Every known key with its current (or default) value.
     *
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $settings = app(self::class);

        return array_combine(
            array_keys(self::DEFAULTS),
            array_map(fn (string $key) => $settings->read($key), array_keys(self::DEFAULTS)),
        );
    }

    /** @return array{name: string, owner: string, address: string, phone: string, email: string} */
    public static function businessProfile(): array
    {
        return self::get('business_profile');
    }

    /** @return list<array{bank: string, account_number: string, account_name: string}> */
    public static function bankAccounts(): array
    {
        return self::get('bank_accounts');
    }

    /** @return list<string> */
    public static function regencies(): array
    {
        return self::get('regencies');
    }

    /** Decimal kg string, e.g. "5000.00". */
    public static function lowStockKg(): string
    {
        return self::get('low_stock_kg');
    }

    public static function offerValidDays(): int
    {
        return self::get('offer_valid_days');
    }

    private function read(string $key, mixed $default = null): mixed
    {
        [$top, $path] = array_pad(explode('.', $key, 2), 2, null);

        $stored = $this->stored();
        $hasDefault = array_key_exists($top, self::DEFAULTS);

        if (! $hasDefault && ! array_key_exists($top, $stored)) {
            return $default;
        }

        $value = $hasDefault
            ? self::coerce(self::DEFAULTS[$top], $stored[$top] ?? null, array_key_exists($top, $stored))
            : $stored[$top];

        return $path === null ? $value : data_get($value, $path, $default);
    }

    /** @param  array<string, mixed>  $values */
    private function write(array $values): void
    {
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                $value = self::coerce(self::DEFAULTS[$key], $value, true);
            }

            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->stored = null;
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        return $this->stored ??= Setting::query()->pluck('value', 'key')->all();
    }

    /** Give a stored value the type of its default. */
    private static function coerce(mixed $default, mixed $value, bool $isStored): mixed
    {
        if (! $isStored || $value === null) {
            return $default;
        }

        return match (true) {
            is_int($default) => (int) $value,
            is_bool($default) => (bool) $value,
            is_string($default) && is_numeric($default) => number_format((float) $value, 2, '.', ''),
            is_string($default) => (string) $value,
            is_array($default) && $default !== [] && ! array_is_list($default) => array_replace($default, (array) $value),
            is_array($default) => array_values((array) $value),
            default => $value,
        };
    }
}
