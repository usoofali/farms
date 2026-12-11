<?php

namespace App\Actions\Flock;

use App\Enums\AllocationStatus;
use App\Enums\BatchStage;
use App\Enums\PermissionName;
use App\Models\FlockAllocation;
use App\Models\FlockDisposal;
use App\Models\User;
use App\Notifications\SystemEventNotification;
use App\Services\FlockPopulationService;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DisposeFlockAction
{
    public function __construct(
        private FlockPopulationService $populationService,
        private FarmNotificationService $notifier,
    ) {}

    /**
     * Record spent-layer sale or formal flock disposal from an allocation.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): FlockDisposal
    {
        /** @var FlockDisposal $disposal */
        $disposal = DB::transaction(function () use ($data, $actor): FlockDisposal {
            /** @var FlockAllocation $allocation */
            $allocation = FlockAllocation::query()
                ->with('batch')
                ->whereKey((int) $data['flock_allocation_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($allocation->status !== AllocationStatus::Active || $allocation->current_population <= 0) {
                throw ValidationException::withMessages([
                    'flock_allocation_id' => 'Selected flock allocation has no active birds to dispose.',
                ]);
            }

            $quantity = (int) $data['quantity'];
            if ($quantity <= 0 || $quantity > $allocation->current_population) {
                throw ValidationException::withMessages([
                    'quantity' => "Disposal quantity cannot exceed available allocation birds ({$allocation->current_population}).",
                ]);
            }

            $unitPrice = isset($data['unit_price']) && $data['unit_price'] !== '' ? (float) $data['unit_price'] : null;
            $totalAmount = isset($data['total_amount']) && $data['total_amount'] !== ''
                ? (float) $data['total_amount']
                : ($unitPrice !== null ? round($quantity * $unitPrice, 2) : null);

            /** @var FlockDisposal $disposal */
            $disposal = FlockDisposal::query()->create([
                'farm_id' => $allocation->farm_id,
                'pen_id' => $allocation->pen_id,
                'poultry_batch_id' => $allocation->poultry_batch_id,
                'flock_allocation_id' => $allocation->id,
                'disposal_date' => $data['disposal_date'],
                'method' => $data['method'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'customer_id' => ! empty($data['customer_id']) ? (int) $data['customer_id'] : null,
                'reason' => $data['reason'],
                'recorded_by' => $actor->id,
                'approved_by' => $actor->id,
            ]);

            $remaining = $allocation->current_population - $quantity;
            $allocation->update([
                'current_population' => $remaining,
                'status' => $remaining === 0 ? AllocationStatus::Disposed : AllocationStatus::Active,
            ]);

            $batch = $allocation->batch;
            $this->populationService->syncProjections(
                $batch,
                $allocation->pen_id !== null ? [$allocation->pen_id] : [],
            );

            if ($batch->fresh()?->current_population === 0 && $batch->stage !== BatchStage::Closed) {
                $batch->update(['stage' => BatchStage::Disposed]);
            }

            return $disposal->loadMissing(['farm:id,name', 'batch:id,batch_code']);
        });

        $this->notifier->notifyFarmUsers(
            farmId: $disposal->farm_id,
            permission: PermissionName::AlertsView->value,
            notification: new SystemEventNotification(
                category: 'Flock Disposal',
                title: "{$disposal->quantity} birds removed from {$disposal->batch->batch_code}",
                message: "{$actor->name} recorded {$disposal->method->label()} of {$disposal->quantity} birds from batch {$disposal->batch->batch_code}. Reason: {$disposal->reason}",
                actionUrl: "/batches/{$disposal->poultry_batch_id}",
                actionLabel: 'View Batch',
                farmName: $disposal->farm->name,
                severity: 'info',
            ),
            excludeUserId: $actor->id,
        );

        return $disposal;
    }
}
