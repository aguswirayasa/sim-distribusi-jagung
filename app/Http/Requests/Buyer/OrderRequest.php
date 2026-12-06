<?php

namespace App\Http\Requests\Buyer;

use App\Http\Requests\Concerns\CustomerFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * B-03 Buat pesanan. The destination regency uses the same allow-list as the
 * customer profile (Settings::regencies(), via CustomerFields).
 */
class OrderRequest extends FormRequest
{
    use CustomerFields;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $customer = $this->customerRules();

        return [
            'qty_kg' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'destination_regency' => $customer['regency'],
            'destination_address' => $customer['address'],
            'requested_date' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'qty_kg' => 'jumlah',
            'destination_regency' => 'kabupaten tujuan',
            'destination_address' => 'alamat tujuan',
            'requested_date' => 'tanggal kirim',
            'notes' => 'catatan',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'qty_kg.numeric' => 'Jumlah harus berupa angka dalam kg.',
            'qty_kg.gt' => 'Jumlah harus lebih dari 0 kg.',
            'qty_kg.decimal' => 'Jumlah paling banyak dua angka di belakang koma.',
            'qty_kg.max' => 'Jumlah paling besar 1.000.000 kg per pesanan.',
            'destination_regency.in' => 'Pilih kabupaten tujuan dari daftar.',
            'requested_date.after_or_equal' => 'Tanggal kirim tidak boleh sebelum hari ini.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('qty_kg'))) {
            // Accept "8000,5" as typed on an Indonesian keyboard.
            $this->merge(['qty_kg' => str_replace(',', '.', trim($this->input('qty_kg')))]);
        }
    }
}
