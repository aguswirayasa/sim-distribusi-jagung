<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** A-05 Kirim penawaran: price per kg, valid until, optional note. */
class PriceOfferRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'price_per_kg' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'valid_until' => ['required', 'date', 'after_or_equal:today'],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'price_per_kg' => 'harga per kg',
            'valid_until' => 'berlaku hingga',
            'admin_note' => 'catatan',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'price_per_kg.numeric' => 'Harga per kg harus berupa angka.',
            'price_per_kg.gt' => 'Harga per kg harus lebih dari Rp 0.',
            'price_per_kg.decimal' => 'Harga per kg paling banyak dua angka di belakang koma.',
            'price_per_kg.max' => 'Harga per kg paling besar Rp 1.000.000.',
            'valid_until.after_or_equal' => 'Tanggal berlaku tidak boleh sebelum hari ini.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('price_per_kg'))) {
            // "5.600" and "Rp 5.600" as typed in Indonesian: dots are thousand separators, a comma is the decimal mark.
            $price = preg_replace('/^Rp\s*/i', '', trim($this->input('price_per_kg')));
            if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $price)) {
                $price = str_replace(['.', ','], ['', '.'], $price);
            } else {
                $price = str_replace(',', '.', $price);
            }
            $this->merge(['price_per_kg' => $price]);
        }
    }
}
