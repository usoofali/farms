<?php

namespace App\Actions\Flock;

use App\Actions\Health\GenerateBatchVaccinationScheduleAction;
use App\Enums\AllocationStatus;
use App\Enums\BatchStage;
use App\Enums\PenStatus;
use App\Enums\PermissionName;
use App\Enums\ProductionCycleStatus;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\Pen;
use App\Models\PoultryBatch;
use App\Models\ProductionCycle;
use App\Models\User;
use App\Services\FlockPopulationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterBatchAction
{
    public function __construct(
        private FlockPopulationService $populationService,
        private GenerateBatchVaccinationScheduleAction $generateVaccinations,
    ) {}

    /**
     * Register a newly acquired poultry batch, its initial production cycle, and initial allocation.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): PoultryBatch
    {
        return DB::transaction(function () use ($data, $actor): PoultryBatch {
            /** @var Farm $farm */
            $farm = Farm::query()->findOrFail((int) $data['origin_farm_id']);
            $initialQuantity = (int) $data['initial_quantity'];
            $unitCost = (float) ($data['unit_cost'] ?? 0);
            $totalCost = isset($data['total_cost']) && $data['total_cost'] !== ''
                ? (float) $data['total_cost']
                : round($initialQuantity * $unitCost, 2);

            $penId = ! empty($data['pen_id']) ? (int) $data['pen_id'] : null;

            if ($penId !== null) {
                /** @var Pen $pen */
                $pen = Pen::query()->whereKey($penId)->lockForUpdate()->firstOrFail();

                if ($pen->farm_id !== $farm->id) {
                    throw ValidationException::withMessages([
                        'pen_id' => 'Selected brooding pen does not belong to the chosen farm.',
                    ]);
                }

                if ($pen->status !== PenStatus::Active) {
                    throw ValidationException::withMessages([
                        'pen_id' => 'Selected pen is not currently active.',
                    ]);
                }

                $available = $pen->availableCapacity();
                if ($initialQuantity > $available) {
                    $overrideAllowed = $actor->can(PermissionName::PensOverrideCapacity->value)
                        && ! empty($data['capacity_override'])
                        && ! empty($data['override_reason']);

                    if (! $overrideAllowed) {
                        throw ValidationException::withMessages([
                            'pen_id' => "Pen capacity exceeded (available: {$available}, requested: {$initialQuantity}).",
                        ]);
                    }
                }
            }

            $batchCode = $this->generateUniqueCode('AIF', $farm->code);
            $cycleCode = str_replace('AIF-', 'CYC-', $batchCode);

            /** @var PoultryBatch $batch */
            $batch = PoultryBatch::query()->create([
                'batch_code' => $batchCode,
                'origin_farm_id' => $farm->id,
                'supplier_id' => ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null,
                'breed' => $data['breed'] ?? null,
                'hatch_date' => $data['hatch_date'],
                'arrival_date' => $data['arrival_date'],
                'ordered_quantity' => ! empty($data['ordered_quantity']) ? (int) $data['ordered_quantity'] : null,
                'initial_quantity' => $initialQuantity,
                'current_population' => $initialQuantity,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'quantity_variance_reason' => $data['quantity_variance_reason'] ?? null,
                'brooding_start_date' => $data['brooding_start_date'] ?? $data['arrival_date'],
                'expected_transfer_date' => $data['expected_transfer_date'] ?? null,
                'stage' => $data['stage'] ?? BatchStage::Brooding->value,
                'arrival_notes' => $data['arrival_notes'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            /** @var ProductionCycle $cycle */
            $cycle = ProductionCycle::query()->create([
                'cycle_code' => $cycleCode,
                'farm_id' => $farm->id,
                'poultry_batch_id' => $batch->id,
                'start_date' => $data['arrival_date'],
                'status' => ProductionCycleStatus::Active,
            ]);

            FlockAllocation::query()->create([
                'poultry_batch_id' => $batch->id,
                'production_cycle_id' => $cycle->id,
                'farm_id' => $farm->id,
                'pen_id' => $penId,
                'initial_quantity' => $initialQuantity,
                'current_population' => $initialQuantity,
                'allocated_at' => $data['arrival_date'],
                'status' => AllocationStatus::Active,
            ]);

            $this->populationService->syncProjections($batch, $penId !== null ? [$penId] : []);
            $this->generateVaccinations->execute($batch);

            return $batch->fresh(['originFarm', 'allocations', 'cycles']) ?? $batch;
        });
    }

    protected function generateUniqueCode(string $prefix, string $farmCode): string
    {
        $year = now()->format('Y');
        $base = sprintf('%s-%s-%s', $prefix, strtoupper($farmCode), $year);
        $count = PoultryBatch::query()
            ->where('batch_code', 'like', "{$base}-%")
            ->count();

        $sequence = $count + 1;

        do {
            $candidate = sprintf('%s-%03d', $base, $sequence);
            $sequence++;
        } while (PoultryBatch::query()->where('batch_code', $candidate)->exists());

        return $candidate;
    }
}
