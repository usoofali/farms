<?php

namespace App\Actions\Flock;

use App\Enums\AllocationStatus;
use App\Enums\BatchStage;
use App\Enums\ProductionCycleStatus;
use App\Models\FlockAllocation;
use App\Models\ProductionCycle;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CloseProductionCycleAction
{
    /**
     * Formally close a production cycle once all birds have been transferred or disposed.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(ProductionCycle $cycle, array $data, User $actor): ProductionCycle
    {
        return DB::transaction(function () use ($cycle, $data, $actor): ProductionCycle {
            /** @var ProductionCycle $lockedCycle */
            $lockedCycle = ProductionCycle::query()
                ->with('batch')
                ->whereKey($cycle->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCycle->status === ProductionCycleStatus::Closed) {
                throw ValidationException::withMessages([
                    'cycle' => 'This production cycle is already closed.',
                ]);
            }

            $remainingBirds = (int) FlockAllocation::query()
                ->where('production_cycle_id', $lockedCycle->id)
                ->where('status', AllocationStatus::Active->value)
                ->sum('current_population');

            if ($remainingBirds > 0) {
                throw ValidationException::withMessages([
                    'cycle' => "Cannot close cycle while {$remainingBirds} live bird(s) remain active. Record mortality or disposal first.",
                ]);
            }

            $lockedCycle->update([
                'status' => ProductionCycleStatus::Closed,
                'end_date' => $data['end_date'] ?? now()->toDateString(),
                'closure_notes' => $data['closure_notes'] ?? null,
                'closed_by' => $actor->id,
                'closed_at' => now(),
            ]);

            $lockedCycle->batch->update([
                'stage' => BatchStage::Closed,
            ]);

            return $lockedCycle->fresh() ?? $lockedCycle;
        });
    }
}
