<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** "Catat stok masuk" (A-03, BB-12). Field names are unique on the stock page so the two modals never share errors. */
class StockInRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'qty_kg' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'moved_at' => ['required', 'date', 'before_or_equal:today'],
            'source_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'qty_kg' => 'jumlah',
            'moved_at' => 'tanggal masuk',
            'source_note' => 'asal stok',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'qty_kg.gt' => 'Jumlah harus lebih dari 0 kg.',
            'qty_kg.decimal' => 'Jumlah paling banyak dua angka di belakang koma.',
            'qty_kg.max' => 'Jumlah paling besar 1.000.000 kg sekali catat.',
            'moved_at.before_or_equal' => 'Tanggal masuk tidak boleh setelah hari ini.',
        ];
    }
}
