<?php

namespace App\Actions\Eggs;

use App\Enums\AllocationStatus;
use App\Enums\EggStockMovementType;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\EggStockMovement;
use App\Models\FlockAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordEggProductionAction
{
    /**
     * Record egg collection for an allocation and grade, updating the egg stock ledger.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): EggProduction
    {
        return DB::transaction(function () use ($data, $actor): EggProduction {
            /** @var FlockAllocation $allocation */
            $allocation = FlockAllocation::query()
                ->whereKey((int) $data['flock_allocation_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($allocation->status !== AllocationStatus::Active || $allocation->pen_id === null) {
                throw ValidationException::withMessages([
                    'flock_allocation_id' => 'Eggs can only be recorded for an active bird group placed in a pen.',
                ]);
            }

            /** @var EggGrade $grade */
            $grade = EggGrade::query()->whereKey((int) $data['egg_grade_id'])->firstOrFail();

            $crates = (int) ($data['crates'] ?? 0);
            $looseEggs = (int) ($data['loose_eggs'] ?? 0);
            $quantityEggs = isset($data['quantity_eggs'])
                ? (int) $data['quantity_eggs']
                : ($crates * $grade->eggs_per_crate) + $looseEggs;

            if ($quantityEggs <= 0) {
                throw ValidationException::withMessages([
                    'quantity_eggs' => 'Egg count must be greater than zero.',
                ]);
            }

            $productionDate = (string) $data['production_date'];

            $duplicate = EggProduction::query()
                ->where('flock_allocation_id', $allocation->id)
                ->whereDate('production_date', $productionDate)
                ->where('egg_grade_id', $grade->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'production_date' => "Eggs for {$grade->name} were already recorded for this bird group on {$productionDate}.",
                ]);
            }

            /** @var EggProduction $production */
            $production = EggProduction::query()->create([
                'farm_id' => $allocation->farm_id,
                'pen_id' => $allocation->pen_id,
                'poultry_batch_id' => $allocation->poultry_batch_id,
                'flock_allocation_id' => $allocation->id,
                'production_date' => $productionDate,
                'egg_grade_id' => $grade->id,
                'quantity_eggs' => $quantityEggs,
                'measured_egg_mass_kg' => ! empty($data['measured_egg_mass_kg']) ? (float) $data['measured_egg_mass_kg'] : null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
                'daily_log_uuid' => $data['daily_log_uuid'] ?? null,
            ]);

            $previousBalance = (int) (EggStockMovement::query()
                ->where('farm_id', $allocation->farm_id)
                ->where('egg_grade_id', $grade->id)
                ->lockForUpdate()
                ->latest('id')
                ->value('balance_after_eggs') ?? 0);

            EggStockMovement::query()->create([
                'farm_id' => $allocation->farm_id,
                'egg_grade_id' => $grade->id,
                'movement_date' => $productionDate,
                'type' => EggStockMovementType::ProductionIn,
                'quantity_eggs' => $quantityEggs,
                'balance_after_eggs' => $previousBalance + $quantityEggs,
                'reference_type' => EggProduction::class,
                'reference_id' => $production->id,
                'reason' => 'Daily egg collection',
                'recorded_by' => $actor->id,
            ]);

            return $production;
        });
    }
}
