<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public const REGENCIES = ['Bangli', 'Karangasem', 'Tabanan'];

    public function definition(): array
    {
        return [
            'user_id' => null,
            'name' => fake()->name(),
            'business_name' => fake()->optional(0.7)->company(),
            'phone' => '0812'.fake()->numerify('########'),
            'regency' => fake()->randomElement(self::REGENCIES),
            'address' => fake()->streetAddress(),
            'notes' => null,
        ];
    }

    /** A customer who registered: linked to a `pembeli` user with the same name. */
    public function withUser(?User $user = null): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user ?? User::factory()->state(['name' => $attributes['name']]),
        ]);
    }
}
