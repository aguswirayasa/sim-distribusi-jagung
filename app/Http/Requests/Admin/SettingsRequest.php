<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A-13 Pengaturan. Keys match App\Support\Settings::DEFAULTS. Blank bank
 * rows and blank regency rows (left by the Alpine "add row" buttons) are
 * dropped before validation.
 */
class SettingsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $banks = collect((array) $this->input('bank_accounts', []))
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => array_map(
                fn ($v) => is_string($v) ? trim(preg_replace('/\s+/', ' ', $v)) : $v,
                array_intersect_key($row, array_flip(['bank', 'account_number', 'account_name'])),
            ))
            ->reject(fn (array $row) => implode('', array_map('strval', $row)) === '')
            ->values()
            ->all();

        $regencies = collect((array) $this->input('regencies', []))
            ->map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/', ' ', $v)) : $v)
            ->reject(fn ($v) => $v === '' || $v === null)
            ->values()
            ->all();

        $this->merge(['bank_accounts' => $banks, 'regencies' => $regencies]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $phone = 'regex:/^\+?[0-9][0-9 \-]{5,28}$/';

        return [
            'business_profile' => ['required', 'array'],
            'business_profile.name' => ['required', 'string', 'max:255'],
            'business_profile.owner' => ['nullable', 'string', 'max:255'],
            'business_profile.address' => ['nullable', 'string', 'max:500'],
            'business_profile.phone' => ['nullable', 'string', 'max:30', $phone],
            'business_profile.email' => ['nullable', 'email', 'max:255'],

            'bank_accounts' => ['present', 'array', 'max:10'],
            'bank_accounts.*.bank' => ['required', 'string', 'max:100'],
            'bank_accounts.*.account_number' => ['required', 'string', 'max:50', 'regex:/^[0-9][0-9 \-.]*$/'],
            'bank_accounts.*.account_name' => ['required', 'string', 'max:255'],

            'regencies' => ['required', 'array', 'min:1', 'max:50'],
            'regencies.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],

            'low_stock_kg' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000'],
            'offer_valid_days' => ['required', 'integer', 'min:1', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'business_profile.name' => 'nama usaha',
            'business_profile.owner' => 'nama pemilik',
            'business_profile.address' => 'alamat usaha',
            'business_profile.phone' => 'telepon usaha',
            'business_profile.email' => 'email usaha',
            'bank_accounts' => 'rekening bank',
            'bank_accounts.*.bank' => 'nama bank',
            'bank_accounts.*.account_number' => 'nomor rekening',
            'bank_accounts.*.account_name' => 'atas nama',
            'regencies' => 'kabupaten tujuan',
            'regencies.*' => 'nama kabupaten',
            'low_stock_kg' => 'batas stok menipis',
            'offer_valid_days' => 'masa berlaku penawaran',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'business_profile.phone.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, tanda hubung, dan + di depan.',
            'bank_accounts.*.account_number.regex' => 'Nomor rekening hanya boleh berisi angka, spasi, titik, dan tanda hubung.',
            'regencies.required' => 'Isi paling sedikit satu kabupaten tujuan.',
            'regencies.min' => 'Isi paling sedikit satu kabupaten tujuan.',
            'regencies.*.distinct' => 'Kabupaten ini tertulis lebih dari sekali.',
            'low_stock_kg.decimal' => 'Batas stok paling banyak dua angka di belakang koma.',
            'offer_valid_days.min' => 'Penawaran berlaku paling sedikit 1 hari.',
            'offer_valid_days.max' => 'Penawaran berlaku paling lama 30 hari.',
        ];
    }
}
