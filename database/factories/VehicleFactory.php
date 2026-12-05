<?php

namespace Database\Factories;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'plate_number' => strtoupper(fake()->unique()->bothify('EA #### ??')),
            'type' => fake()->randomElement(['Truk engkel', 'Truk tronton', 'Truk fuso']),
            'capacity_kg' => '10000.00',
            'is_active' => true,
            'notes' => null,
        ];
    }

    public function capacity(int|string $kg): static
    {
        return $this->state(['capacity_kg' => $kg]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
