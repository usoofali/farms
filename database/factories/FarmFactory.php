<?php

namespace Database\Factories;

use App\Enums\FarmStatus;
use App\Models\Farm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Farm>
 */
class FarmFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('FRM???')),
            'name' => fake()->city().' Poultry Farm',
            'location' => fake()->city().', Zamfara State',
            'address' => fake()->streetAddress(),
            'latitude' => fake()->latitude(11.5, 13.0),
            'longitude' => fake()->longitude(5.5, 7.2),
            'phone' => fake()->phoneNumber(),
            'status' => FarmStatus::Active,
            'established_year' => fake()->numberBetween(2015, 2026),
            'notes' => null,
        ];
    }
}
