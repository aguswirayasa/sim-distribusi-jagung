<?php

namespace App\Http\Requests\Concerns;

use App\Support\Settings;
use Illuminate\Validation\Rule;

/**
 * The customer profile fields (PLAN §6 `customers`) shared by registration,
 * the buyer's profile page and the admin customer form, so all three
 * validate the same way. The regency must be one of Settings::regencies();
 * a customer's current regency stays valid after it is removed from Settings.
 */
trait CustomerFields
{
    /** @return array<string, array<int, mixed>> */
    protected function customerRules(?string $currentRegency = null): array
    {
        $regencies = Settings::regencies();

        if ($currentRegency !== null && ! in_array($currentRegency, $regencies, true)) {
            $regencies[] = $currentRegency;
        }

        return [
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 \-]{5,28}$/'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'regency' => ['required', 'string', Rule::in($regencies)],
            'address' => ['required', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    protected function customerAttributes(): array
    {
        return [
            'name' => 'nama',
            'phone' => 'nomor telepon',
            'business_name' => 'nama usaha',
            'regency' => 'kabupaten',
            'address' => 'alamat',
            'notes' => 'catatan',
        ];
    }

    /** @return array<string, string> */
    protected function customerMessages(): array
    {
        return [
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, tanda hubung, dan + di depan.',
            'regency.in' => 'Pilih kabupaten dari daftar.',
        ];
    }

    /** Trim the phone number before validating. */
    protected function prepareCustomerFields(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => trim($this->input('phone'))]);
        }
    }
}
