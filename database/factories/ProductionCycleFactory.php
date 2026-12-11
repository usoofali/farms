<?php

namespace Database\Factories;

use App\Enums\ProductionCycleStatus;
use App\Models\Farm;
use App\Models\PoultryBatch;
use App\Models\ProductionCycle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductionCycle>
 */
class ProductionCycleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cycle_code' => 'CYC-'.now()->year.'-'.fake()->unique()->numerify('###'),
            'farm_id' => Farm::factory(),
            'poultry_batch_id' => PoultryBatch::factory(),
            'start_date' => now()->subDays(14)->toDateString(),
            'laying_start_date' => null,
            'end_date' => null,
            'status' => ProductionCycleStatus::Active,
            'closure_notes' => null,
            'closed_by' => null,
            'closed_at' => null,
        ];
    }
}
