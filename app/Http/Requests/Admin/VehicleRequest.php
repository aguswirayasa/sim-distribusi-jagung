<?php

namespace App\Http\Requests\Admin;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Vehicle form (A-06). The plate is stored upper-case with single spaces
 * between its parts ("ea9001dm" → "EA 9001 DM"), so the unique rule also
 * catches the same plate typed differently (BB-13).
 */
class VehicleRequest extends FormRequest
{
    /** Region letters, number, suffix letters, e.g. EA 9001 DM or B 1234 XYZ. */
    private const PLATE = '/^([A-Z]{1,2}) ?(\d{1,4}) ?([A-Z]{0,3})$/';

    protected function prepareForValidation(): void
    {
        $plate = strtoupper(preg_replace('/\s+/', ' ', trim((string) $this->input('plate_number'))));

        if (preg_match(self::PLATE, $plate, $parts)) {
            $plate = trim("{$parts[1]} {$parts[2]} {$parts[3]}");
        }

        $this->merge([
            'plate_number' => $plate,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $vehicle = $this->route('vehicle');

        return [
            'plate_number' => [
                'required', 'string', 'max:20', 'regex:'.self::PLATE,
                Rule::unique('vehicles', 'plate_number')->ignore($vehicle instanceof Vehicle ? $vehicle->id : null),
            ],
            'type' => ['required', 'string', 'max:100'],
            'capacity_kg' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100000'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'plate_number' => 'plat nomor',
            'type' => 'jenis kendaraan',
            'capacity_kg' => 'kapasitas',
            'notes' => 'catatan',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'plate_number.unique' => 'Plat nomor sudah dipakai kendaraan lain.',
            'plate_number.regex' => 'Tulis plat nomor seperti EA 1234 AB.',
            'capacity_kg.decimal' => 'Kapasitas paling banyak dua angka di belakang koma.',
            'capacity_kg.max' => 'Kapasitas paling besar 100.000 kg.',
        ];
    }
}
