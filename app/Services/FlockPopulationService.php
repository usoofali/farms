<?php

namespace App\Services;

use App\Enums\AllocationStatus;
use App\Models\FlockAllocation;
use App\Models\Pen;
use App\Models\PoultryBatch;
use Illuminate\Support\Facades\DB;

class FlockPopulationService
{
    /**
     * Synchronize cached batch and pen population projections from authoritative active allocations.
     *
     * @param  list<int>  $penIds
     */
    public function syncProjections(PoultryBatch $batch, array $penIds = []): void
    {
        $batchPopulation = (int) FlockAllocation::query()
            ->where('poultry_batch_id', $batch->id)
            ->where('status', AllocationStatus::Active->value)
            ->sum('current_population');

        if ($batch->current_population !== $batchPopulation) {
            $batch->forceFill(['current_population' => $batchPopulation])->save();
        }

        $uniquePenIds = array_values(array_unique(array_filter($penIds, static fn (mixed $id): bool => (int) $id > 0)));

        foreach ($uniquePenIds as $penId) {
            $penPopulation = (int) FlockAllocation::query()
                ->where('pen_id', $penId)
                ->where('status', AllocationStatus::Active->value)
                ->sum('current_population');

            Pen::query()->whereKey($penId)->update([
                'current_population' => $penPopulation,
            ]);
        }
    }

    /**
     * Reconcile all batch and pen cached populations against active flock allocations.
     *
     * @return array{batches_fixed: int, pens_fixed: int}
     */
    public function reconcileAll(): array
    {
        return DB::transaction(function (): array {
            $batchesFixed = 0;
            $pensFixed = 0;

            $batchTotals = FlockAllocation::query()
                ->where('status', AllocationStatus::Active->value)
                ->selectRaw('poultry_batch_id, SUM(current_population) as total_pop')
                ->groupBy('poultry_batch_id')
                ->pluck('total_pop', 'poultry_batch_id');

            foreach (PoultryBatch::query()->cursor() as $batch) {
                $expected = (int) ($batchTotals[$batch->id] ?? 0);
                if ($batch->current_population !== $expected) {
                    $batch->forceFill(['current_population' => $expected])->save();
                    $batchesFixed++;
                }
            }

            $penTotals = FlockAllocation::query()
                ->where('status', AllocationStatus::Active->value)
                ->whereNotNull('pen_id')
                ->selectRaw('pen_id, SUM(current_population) as total_pop')
                ->groupBy('pen_id')
                ->pluck('total_pop', 'pen_id');

            foreach (Pen::query()->cursor() as $pen) {
                $expected = (int) ($penTotals[$pen->id] ?? 0);
                if ($pen->current_population !== $expected) {
                    $pen->forceFill(['current_population' => $expected])->save();
                    $pensFixed++;
                }
            }

            return [
                'batches_fixed' => $batchesFixed,
                'pens_fixed' => $pensFixed,
            ];
        });
    }
}
