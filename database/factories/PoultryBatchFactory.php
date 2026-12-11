<?php

namespace Database\Factories;

use App\Enums\BatchStage;
use App\Models\Farm;
use App\Models\PoultryBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PoultryBatch>
 */
class PoultryBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $qty = 2800;

        return [
            'batch_code' => 'AIF-TST-'.now()->year.'-'.fake()->unique()->numerify('###'),
            'origin_farm_id' => Farm::factory(),
            'supplier_id' => null,
            'breed' => 'ISA Brown',
            'hatch_date' => now()->subDays(14)->toDateString(),
            'arrival_date' => now()->subDays(14)->toDateString(),
            'ordered_quantity' => $qty,
            'initial_quantity' => $qty,
            'current_population' => $qty,
            'unit_cost' => 1200,
            'total_cost' => $qty * 1200,
            'quantity_variance_reason' => null,
            'brooding_start_date' => now()->subDays(14)->toDateString(),
            'expected_transfer_date' => now()->addWeeks(4)->toDateString(),
            'stage' => BatchStage::Brooding,
            'arrival_notes' => null,
            'recorded_by' => User::factory(),
        ];
    }
}
