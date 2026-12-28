<?php

namespace App\Actions\Operations;

use App\Actions\Eggs\RecordEggProductionAction;
use App\Actions\Flock\RecordMortalityAction;
use App\Actions\Inventory\RecordInventoryTransactionAction;
use App\Enums\AllocationStatus;
use App\Enums\HealthRecordType;
use App\Enums\InventoryTransactionType;
use App\Enums\MortalityType;
use App\Models\EggProduction;
use App\Models\FlockAllocation;
use App\Models\HealthRecord;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\MortalityRecord;
use App\Models\Pen;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubmitDailyPenLogAction
{
    public function __construct(
        private RecordEggProductionAction $recordEggs,
        private RecordMortalityAction $recordMortality,
        private RecordInventoryTransactionAction $recordInventory,
    ) {}

    /**
     * Atomically record daily eggs (by grade), mortality/culling, feed issued, and optional drugs for a pen.
     *
     * @param  array<string, mixed>  $data
     * @return array{daily_log_uuid: string, total_eggs: int, mortality_recorded: int, feed_kg: float}
     */
    public function execute(array $data, User $actor): array
    {
        $dailyLogUuid = ! empty($data['daily_log_uuid'])
            ? (string) $data['daily_log_uuid']
            : Str::uuid()->toString();

        $alreadySubmitted = EggProduction::query()->where('daily_log_uuid', $dailyLogUuid)->exists()
            || MortalityRecord::query()->where('daily_log_uuid', $dailyLogUuid)->exists()
            || InventoryTransaction::query()->where('daily_log_uuid', $dailyLogUuid)->exists()
            || HealthRecord::query()->where('daily_log_uuid', $dailyLogUuid)->exists();

        if ($alreadySubmitted) {
            throw ValidationException::withMessages([
                'daily_log_uuid' => 'This daily pen sheet was already saved.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $dailyLogUuid): array {
            /** @var Pen $pen */
            $pen = Pen::query()->whereKey((int) $data['pen_id'])->lockForUpdate()->firstOrFail();

            $activeAllocations = FlockAllocation::query()
                ->where('pen_id', $pen->id)
                ->where('status', AllocationStatus::Active->value)
                ->where('current_population', '>', 0)
                ->lockForUpdate()
                ->get();

            if ($activeAllocations->isEmpty()) {
                throw ValidationException::withMessages([
                    'pen_id' => 'This pen has no live birds right now.',
                ]);
            }

            /** @var FlockAllocation|null $targetAllocation */
            $targetAllocation = null;

            if ($activeAllocations->count() === 1) {
                $targetAllocation = $activeAllocations->first();
            } else {
                $chosenId = ! empty($data['flock_allocation_id']) ? (int) $data['flock_allocation_id'] : null;
                $targetAllocation = $activeAllocations->firstWhere('id', $chosenId);

                if ($targetAllocation === null) {
                    throw ValidationException::withMessages([
                        'flock_allocation_id' => 'This pen has multiple bird batches. Please choose which batch you are recording.',
                    ]);
                }
            }

            $logDate = (string) $data['log_date'];
            $totalEggsRecorded = 0;

            /** @var list<array<string, mixed>> $eggLines */
            $eggLines = $data['eggs'] ?? [];

            foreach ($eggLines as $line) {
                $crates = (int) ($line['crates'] ?? 0);
                $loose = (int) ($line['loose_eggs'] ?? 0);

                if ($crates <= 0 && $loose <= 0) {
                    continue;
                }

                $production = $this->recordEggs->execute([
                    'flock_allocation_id' => $targetAllocation->id,
                    'production_date' => $logDate,
                    'egg_grade_id' => (int) $line['egg_grade_id'],
                    'crates' => $crates,
                    'loose_eggs' => $loose,
                    'notes' => $data['notes'] ?? null,
                    'daily_log_uuid' => $dailyLogUuid,
                ], $actor);

                $totalEggsRecorded += $production->quantity_eggs;
            }

            $mortalityQty = (int) ($data['mortality_quantity'] ?? 0);
            if ($mortalityQty > 0) {
                $this->recordMortality->execute([
                    'flock_allocation_id' => $targetAllocation->id,
                    'record_date' => $logDate,
                    'type' => $data['mortality_type'] ?? MortalityType::Mortality->value,
                    'quantity' => $mortalityQty,
                    'reason' => $data['mortality_reason'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'daily_log_uuid' => $dailyLogUuid,
                ], $actor);
            }

            $feedKgTotal = 0.0;
            $feedQty = ! empty($data['feed_quantity']) ? (float) $data['feed_quantity'] : 0.0;

            if ($feedQty > 0 && empty($data['feed_item_id'])) {
                throw ValidationException::withMessages([
                    'feed_item_id' => 'Please select a feed type for the feed quantity you entered.',
                ]);
            }

            if ($feedQty > 0 && ! empty($data['feed_item_id'])) {
                /** @var InventoryItem $feedItem */
                $feedItem = InventoryItem::query()
                    ->whereKey((int) $data['feed_item_id'])
                    ->where('farm_id', $pen->farm_id)
                    ->firstOrFail();

                $feedUnit = (string) ($data['feed_unit'] ?? $feedItem->default_pack_unit);
                $splitFeedAcrossPen = (bool) ($data['split_feed_across_pen'] ?? false);

                if ($splitFeedAcrossPen && $activeAllocations->count() > 1) {
                    $totalPenBirds = max(1, (int) $activeAllocations->sum('current_population'));
                    $totalBaseFeed = $feedItem->convertToBaseQuantity($feedQty, $feedUnit);
                    $allocatedSoFar = 0.0;
                    $lastIndex = $activeAllocations->count() - 1;

                    foreach ($activeAllocations->values() as $idx => $alloc) {
                        $shareKg = $idx === $lastIndex
                            ? round($totalBaseFeed - $allocatedSoFar, 3)
                            : round($totalBaseFeed * ($alloc->current_population / $totalPenBirds), 3);

                        $allocatedSoFar += $shareKg;

                        if ($shareKg <= 0) {
                            continue;
                        }

                        $tx = $this->recordInventory->execute([
                            'inventory_item_id' => $feedItem->id,
                            'type' => InventoryTransactionType::Issue->value,
                            'input_quantity' => $shareKg,
                            'input_unit' => $feedItem->base_unit,
                            'transaction_date' => $logDate,
                            'poultry_batch_id' => $alloc->poultry_batch_id,
                            'flock_allocation_id' => $alloc->id,
                            'pen_id' => $pen->id,
                            'reason' => 'Daily pen feed issue (split across pen batches)',
                            'daily_log_uuid' => $dailyLogUuid,
                        ], $actor);

                        $feedKgTotal += abs((float) $tx->quantity_base);
                    }
                } else {
                    $tx = $this->recordInventory->execute([
                        'inventory_item_id' => $feedItem->id,
                        'type' => InventoryTransactionType::Issue->value,
                        'input_quantity' => $feedQty,
                        'input_unit' => $feedUnit,
                        'transaction_date' => $logDate,
                        'poultry_batch_id' => $targetAllocation->poultry_batch_id,
                        'flock_allocation_id' => $targetAllocation->id,
                        'pen_id' => $pen->id,
                        'reason' => 'Daily pen feed issue',
                        'daily_log_uuid' => $dailyLogUuid,
                    ], $actor);

                    $feedKgTotal = abs((float) $tx->quantity_base);
                }
            }

            if (! empty($data['medication_name'])) {
                HealthRecord::query()->create([
                    'farm_id' => $pen->farm_id,
                    'poultry_batch_id' => $targetAllocation->poultry_batch_id,
                    'pen_id' => $pen->id,
                    'flock_allocation_id' => $targetAllocation->id,
                    'record_date' => $logDate,
                    'type' => HealthRecordType::Medication,
                    'title' => (string) $data['medication_name'],
                    'medication_name' => (string) $data['medication_name'],
                    'dosage' => $data['medication_dosage'] ?? null,
                    'cost' => ! empty($data['medication_cost']) ? (float) $data['medication_cost'] : 0,
                    'notes' => $data['notes'] ?? null,
                    'recorded_by' => $actor->id,
                    'daily_log_uuid' => $dailyLogUuid,
                ]);
            }

            if ($totalEggsRecorded === 0 && $mortalityQty === 0 && $feedKgTotal <= 0.0 && empty($data['medication_name'])) {
                throw ValidationException::withMessages([
                    'pen_id' => 'Please enter at least eggs, dead/removed birds, feed, or medication before saving.',
                ]);
            }

            return [
                'daily_log_uuid' => $dailyLogUuid,
                'total_eggs' => $totalEggsRecorded,
                'mortality_recorded' => $mortalityQty,
                'feed_kg' => round($feedKgTotal, 3),
            ];
        });
    }
}
