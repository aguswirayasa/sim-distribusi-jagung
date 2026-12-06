<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Driver form (A-07). The licence number is stored upper-case without extra spaces. */
class DriverRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $licence = preg_replace('/\s+/', ' ', trim((string) $this->input('license_number')));

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'phone' => trim((string) $this->input('phone')),
            'license_number' => $licence === '' ? null : strtoupper($licence),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 \-]{5,28}$/'],
            'license_number' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9 \-\/.]*$/'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'phone' => 'nomor telepon',
            'license_number' => 'nomor SIM',
            'notes' => 'catatan',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, tanda hubung, dan + di depan.',
            'license_number.regex' => 'Nomor SIM hanya boleh berisi huruf, angka, spasi, dan tanda hubung.',
        ];
    }
}
