<?php

namespace Database\Factories;

use App\Enums\AllocationStatus;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\PoultryBatch;
use App\Models\ProductionCycle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FlockAllocation>
 */
class FlockAllocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'poultry_batch_id' => PoultryBatch::factory(),
            'production_cycle_id' => ProductionCycle::factory(),
            'farm_id' => Farm::factory(),
            'pen_id' => null,
            'initial_quantity' => 2800,
            'current_population' => 2800,
            'allocated_at' => now()->toDateString(),
            'status' => AllocationStatus::Active,
        ];
    }
}
