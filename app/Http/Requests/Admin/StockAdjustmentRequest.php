<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** "Penyesuaian" (A-03): a positive amount plus a direction, turned into a signed kg string. */
class StockAdjustmentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'direction' => ['required', 'in:tambah,kurang'],
            'adjustment_kg' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'adjustment_date' => ['required', 'date', 'before_or_equal:today'],
            'adjustment_note' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'direction' => 'jenis penyesuaian',
            'adjustment_kg' => 'jumlah',
            'adjustment_date' => 'tanggal',
            'adjustment_note' => 'alasan',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'adjustment_kg.gt' => 'Jumlah harus lebih dari 0 kg.',
            'adjustment_kg.decimal' => 'Jumlah paling banyak dua angka di belakang koma.',
            'adjustment_date.before_or_equal' => 'Tanggal tidak boleh setelah hari ini.',
        ];
    }

    /** Signed kg for StockService::recordAdjustment(): "-250.5" when reducing. */
    public function signedQty(): string
    {
        $qty = (string) $this->validated('adjustment_kg');

        return $this->validated('direction') === 'kurang' ? '-'.$qty : $qty;
    }
}
