<?php

namespace App\Actions\Health;

use App\Actions\Inventory\RecordInventoryTransactionAction;
use App\Enums\InventoryTransactionType;
use App\Enums\VaccinationStatus;
use App\Models\User;
use App\Models\VaccinationRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompleteVaccinationAction
{
    public function __construct(
        private RecordInventoryTransactionAction $recordInventoryTransaction,
    ) {}

    /**
     * Mark a vaccination task as completed with required administration details.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(VaccinationRecord $record, array $data, User $actor): VaccinationRecord
    {
        return DB::transaction(function () use ($record, $data, $actor): VaccinationRecord {
            /** @var VaccinationRecord $locked */
            $locked = VaccinationRecord::query()
                ->whereKey($record->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === VaccinationStatus::Completed) {
                throw ValidationException::withMessages([
                    'vaccination' => 'This vaccination has already been marked as done.',
                ]);
            }

            $inventoryItemId = ! empty($data['inventory_item_id']) ? (int) $data['inventory_item_id'] : null;
            $quantityUsed = ! empty($data['quantity_used']) ? (float) $data['quantity_used'] : null;

            if ($inventoryItemId !== null && $quantityUsed !== null && $quantityUsed > 0) {
                $this->recordInventoryTransaction->execute([
                    'inventory_item_id' => $inventoryItemId,
                    'type' => InventoryTransactionType::Issue->value,
                    'input_quantity' => $quantityUsed,
                    'input_unit' => (string) ($data['inventory_unit'] ?? 'dose'),
                    'transaction_date' => $data['administered_date'],
                    'poultry_batch_id' => $locked->poultry_batch_id,
                    'reason' => "Vaccination: {$locked->vaccine_name}",
                ], $actor);
            }

            $locked->update([
                'administered_date' => $data['administered_date'],
                'status' => VaccinationStatus::Completed,
                'birds_vaccinated' => (int) $data['birds_vaccinated'],
                'inventory_item_id' => $inventoryItemId,
                'quantity_used' => $quantityUsed,
                'administered_by' => $data['administered_by'],
                'observations' => $data['observations'] ?? null,
                'recorded_by' => $actor->id,
            ]);

            return $locked->fresh() ?? $locked;
        });
    }
}
