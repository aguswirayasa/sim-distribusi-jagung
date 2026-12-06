<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ParsesIndonesianNumbers;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The record-payment modal (A-09). The amount accepts "Rp 20.000.000" or
 * "20000000,50". The R7 rules (deal price, not above the balance) are
 * checked by PaymentService under the order lock; its message comes back
 * under `amount`. Field names are unique on the page (`_form` = payment).
 */
class RecordPaymentRequest extends FormRequest
{
    use ParsesIndonesianNumbers;

    /** Proof upload limit in kilobytes (4 MB). */
    public const PROOF_MAX_KB = 4096;

    protected function prepareForValidation(): void
    {
        $this->mergeIndonesianNumbers(['amount'], stripRupiah: true);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'bank_name' => ['required', 'string', 'max:100'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:'.self::PROOF_MAX_KB],
            'payment_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'order_id' => 'pesanan',
            'amount' => 'jumlah',
            'paid_at' => 'tanggal bayar',
            'bank_name' => 'bank',
            'reference_no' => 'nomor referensi',
            'proof' => 'bukti transfer',
            'payment_notes' => 'catatan',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.numeric' => 'Jumlah harus berupa angka.',
            'amount.gt' => 'Jumlah pembayaran harus lebih dari Rp 0.',
            'amount.decimal' => 'Jumlah paling banyak dua angka di belakang koma.',
            'paid_at.before_or_equal' => 'Tanggal bayar tidak boleh setelah hari ini.',
            'proof.mimes' => 'Bukti transfer harus berupa gambar JPG, PNG, WEBP atau PDF.',
            'proof.mimetypes' => 'Bukti transfer harus berupa gambar JPG, PNG, WEBP atau PDF.',
            'proof.max' => 'Bukti transfer paling besar 4 MB.',
        ];
    }

    /** The amount as a 2-decimal string for PaymentService. */
    public function amount(): string
    {
        return bcadd((string) $this->validated('amount'), '0', 2);
    }
}
