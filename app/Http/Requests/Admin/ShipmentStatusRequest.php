<?php

namespace App\Http\Requests\Admin;

use App\Enums\ShipmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The "next status" confirm. `to` is the status the button expects to reach. */
class ShipmentStatusRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'to' => ['required', Rule::enum(ShipmentStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['to' => 'status tujuan', 'note' => 'catatan'];
    }

    public function target(): ShipmentStatus
    {
        return ShipmentStatus::from($this->validated('to'));
    }
}
