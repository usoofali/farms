<?php

namespace Database\Factories;

use App\Enums\PenStatus;
use App\Enums\PenType;
use App\Models\Farm;
use App\Models\Pen;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pen>
 */
class PenFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'farm_id' => Farm::factory(),
            'code' => 'PEN-'.fake()->unique()->numerify('##'),
            'name' => 'Pen '.fake()->numberBetween(1, 20),
            'type' => PenType::Layer,
            'capacity' => 2800,
            'current_population' => 0,
            'status' => PenStatus::Active,
            'notes' => null,
        ];
    }
}
