<?php

namespace App\Actions\Flock;

use App\Enums\AllocationStatus;
use App\Enums\BatchStage;
use App\Enums\PenStatus;
use App\Enums\PermissionName;
use App\Models\BatchTransfer;
use App\Models\FlockAllocation;
use App\Models\Pen;
use App\Models\PoultryBatch;
use App\Models\User;
use App\Services\FlockPopulationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferBatchAction
{
    public function __construct(
        private FlockPopulationService $populationService,
    ) {}

    /**
     * Transfer birds from an active allocation into a destination pen (same farm or inter-farm).
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(PoultryBatch $batch, array $data, User $actor): BatchTransfer
    {
        return DB::transaction(function () use ($batch, $data, $actor): BatchTransfer {
            /** @var FlockAllocation $source */
            $source = FlockAllocation::query()
                ->whereKey((int) $data['from_allocation_id'])
                ->where('poultry_batch_id', $batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($source->status !== AllocationStatus::Active || $source->current_population <= 0) {
                throw ValidationException::withMessages([
                    'from_allocation_id' => 'Selected source allocation has no active birds to transfer.',
                ]);
            }

            $quantity = (int) $data['quantity'];
            if ($quantity <= 0 || $quantity > $source->current_population) {
                throw ValidationException::withMessages([
                    'quantity' => "Transfer quantity must be between 1 and {$source->current_population}.",
                ]);
            }

            /** @var Pen $toPen */
            $toPen = Pen::query()
                ->whereKey((int) $data['to_pen_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($toPen->status !== PenStatus::Active) {
                throw ValidationException::withMessages([
                    'to_pen_id' => 'Destination pen must be active before receiving birds.',
                ]);
            }

            if ($source->pen_id !== null && $source->pen_id === $toPen->id) {
                throw ValidationException::withMessages([
                    'to_pen_id' => 'Destination pen must be different from the source pen.',
                ]);
            }

            $availableCapacity = $toPen->availableCapacity();
            $isOverride = false;
            $overrideReason = null;
            $approvedBy = null;

            if ($quantity > $availableCapacity) {
                $wantsOverride = ! empty($data['capacity_override']);

                if (! $wantsOverride || ! $actor->can(PermissionName::PensOverrideCapacity->value)) {
                    throw ValidationException::withMessages([
                        'quantity' => "Transfer exceeds destination pen available capacity ({$availableCapacity} birds available).",
                    ]);
                }

                if (empty($data['override_reason'])) {
                    throw ValidationException::withMessages([
                        'override_reason' => 'A reason is required when overriding pen capacity.',
                    ]);
                }

                $isOverride = true;
                $overrideReason = (string) $data['override_reason'];
                $approvedBy = $actor->id;
            }

            $remainingSource = $source->current_population - $quantity;
            $source->update([
                'current_population' => $remainingSource,
                'status' => $remainingSource === 0 ? AllocationStatus::TransferredOut : AllocationStatus::Active,
            ]);

            /** @var FlockAllocation|null $existingTarget */
            $existingTarget = FlockAllocation::query()
                ->where('poultry_batch_id', $batch->id)
                ->where('production_cycle_id', $source->production_cycle_id)
                ->where('pen_id', $toPen->id)
                ->where('status', AllocationStatus::Active->value)
                ->lockForUpdate()
                ->first();

            if ($existingTarget !== null) {
                $existingTarget->update([
                    'initial_quantity' => $existingTarget->initial_quantity + $quantity,
                    'current_population' => $existingTarget->current_population + $quantity,
                ]);
                $toAllocation = $existingTarget;
            } else {
                /** @var FlockAllocation $toAllocation */
                $toAllocation = FlockAllocation::query()->create([
                    'poultry_batch_id' => $batch->id,
                    'production_cycle_id' => $source->production_cycle_id,
                    'farm_id' => $toPen->farm_id,
                    'pen_id' => $toPen->id,
                    'initial_quantity' => $quantity,
                    'current_population' => $quantity,
                    'allocated_at' => $data['transfer_date'],
                    'status' => AllocationStatus::Active,
                ]);
            }

            /** @var BatchTransfer $transfer */
            $transfer = BatchTransfer::query()->create([
                'poultry_batch_id' => $batch->id,
                'from_allocation_id' => $source->id,
                'to_allocation_id' => $toAllocation->id,
                'from_farm_id' => $source->farm_id,
                'from_pen_id' => $source->pen_id,
                'to_farm_id' => $toPen->farm_id,
                'to_pen_id' => $toPen->id,
                'transfer_date' => $data['transfer_date'],
                'quantity' => $quantity,
                'capacity_override' => $isOverride,
                'override_reason' => $overrideReason,
                'approved_by' => $approvedBy,
                'recorded_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($batch->stage === BatchStage::Brooding) {
                $batch->update(['stage' => BatchStage::Growing]);
            }

            $affectedPens = array_values(array_filter([
                $source->pen_id,
                $toPen->id,
            ]));

            $this->populationService->syncProjections($batch, $affectedPens);

            return $transfer;
        });
    }
}
