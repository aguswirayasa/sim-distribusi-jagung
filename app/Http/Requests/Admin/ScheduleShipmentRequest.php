<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The schedule form (A-08), for a new shipment and for a reschedule. The R4
 * rules (capacity, availability) are checked by ShipmentService under locks;
 * its errors come back under vehicle_id / driver_id / scheduled_date.
 */
class ScheduleShipmentRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'order_id' => [$this->isMethod('post') ? 'required' : 'prohibited', 'integer', 'exists:orders,id'],
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'scheduled_date' => ['required', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'order_id' => 'pesanan',
            'vehicle_id' => 'kendaraan',
            'driver_id' => 'pengemudi',
            'scheduled_date' => 'tanggal kirim',
            'notes' => 'catatan',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'vehicle_id.required' => 'Pilih kendaraan.',
            'driver_id.required' => 'Pilih pengemudi.',
            'scheduled_date.after_or_equal' => 'Tanggal kirim tidak boleh sebelum hari ini.',
        ];
    }
}
