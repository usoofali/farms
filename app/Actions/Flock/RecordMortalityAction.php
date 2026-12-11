<?php

namespace App\Actions\Flock;

use App\Enums\AllocationStatus;
use App\Models\FlockAllocation;
use App\Models\MortalityRecord;
use App\Models\User;
use App\Services\FlockPopulationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordMortalityAction
{
    public function __construct(
        private FlockPopulationService $populationService,
    ) {}

    /**
     * Record mortality or deliberate culling against an authoritative flock allocation.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): MortalityRecord
    {
        return DB::transaction(function () use ($data, $actor): MortalityRecord {
            /** @var FlockAllocation $allocation */
            $allocation = FlockAllocation::query()
                ->with('batch')
                ->whereKey((int) $data['flock_allocation_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($allocation->status !== AllocationStatus::Active || $allocation->current_population <= 0) {
                throw ValidationException::withMessages([
                    'flock_allocation_id' => 'Selected flock allocation has no active birds.',
                ]);
            }

            $quantity = (int) $data['quantity'];
            if ($quantity <= 0 || $quantity > $allocation->current_population) {
                throw ValidationException::withMessages([
                    'quantity' => "Mortality/culling quantity cannot exceed available allocation birds ({$allocation->current_population}).",
                ]);
            }

            /** @var MortalityRecord $record */
            $record = MortalityRecord::query()->create([
                'farm_id' => $allocation->farm_id,
                'pen_id' => $allocation->pen_id,
                'poultry_batch_id' => $allocation->poultry_batch_id,
                'flock_allocation_id' => $allocation->id,
                'record_date' => $data['record_date'],
                'type' => $data['type'],
                'quantity' => $quantity,
                'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $actor->id,
                'daily_log_uuid' => $data['daily_log_uuid'] ?? null,
            ]);

            $remaining = $allocation->current_population - $quantity;
            $allocation->update([
                'current_population' => $remaining,
                'status' => $remaining === 0 ? AllocationStatus::Disposed : AllocationStatus::Active,
            ]);

            $this->populationService->syncProjections(
                $allocation->batch,
                $allocation->pen_id !== null ? [$allocation->pen_id] : [],
            );

            return $record;
        });
    }
}
