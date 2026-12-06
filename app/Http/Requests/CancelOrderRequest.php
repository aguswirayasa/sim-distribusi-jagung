<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Cancel an order: optional reason for the buyer (B-09), required for the admin (A-04). */
class CancelOrderRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'cancel_reason' => [$this->user()?->isAdmin() ? 'required' : 'nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['cancel_reason' => 'alasan'];
    }
}
