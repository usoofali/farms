<?php

namespace App\Actions\Inventory;

use App\Enums\InventoryTransactionType;
use App\Enums\PermissionName;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordInventoryTransactionAction
{
    /**
     * Post a canonical inventory movement with unit conversion and row-level locking.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): InventoryTransaction
    {
        return DB::transaction(function () use ($data, $actor): InventoryTransaction {
            /** @var InventoryItem $item */
            $item = InventoryItem::query()
                ->whereKey((int) $data['inventory_item_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $type = InventoryTransactionType::from((string) $data['type']);
            $inputQuantity = (float) $data['input_quantity'];
            $inputUnit = (string) ($data['input_unit'] ?? $item->base_unit);

            if ($inputQuantity == 0.0) {
                throw ValidationException::withMessages([
                    'input_quantity' => 'Quantity cannot be zero.',
                ]);
            }

            if ($type !== InventoryTransactionType::Adjustment && $inputQuantity < 0) {
                throw ValidationException::withMessages([
                    'input_quantity' => 'Quantity must be greater than zero.',
                ]);
            }

            if (in_array($type, [InventoryTransactionType::Adjustment, InventoryTransactionType::Wastage], true) && empty($data['reason'])) {
                throw ValidationException::withMessages([
                    'reason' => 'Please enter a reason for this stock correction or wastage.',
                ]);
            }

            $baseMagnitude = $item->convertToBaseQuantity(abs($inputQuantity), $inputUnit);
            $signedBaseDelta = match ($type) {
                InventoryTransactionType::Receipt,
                InventoryTransactionType::Return,
                InventoryTransactionType::TransferIn => $baseMagnitude,
                InventoryTransactionType::Adjustment => $inputQuantity >= 0 ? $baseMagnitude : -$baseMagnitude,
                default => -$baseMagnitude,
            };

            $currentStock = (float) $item->current_stock;
            $newBalance = round($currentStock + $signedBaseDelta, 3);

            if ($newBalance < 0) {
                $allowNegative = $type === InventoryTransactionType::Adjustment
                    && $actor->can(PermissionName::InventoryAdjust->value)
                    && ! empty($data['allow_negative']);

                if (! $allowNegative) {
                    throw ValidationException::withMessages([
                        'input_quantity' => "Not enough stock for {$item->name}. Available: {$currentStock} {$item->base_unit}.",
                    ]);
                }
            }

            $item->update([
                'current_stock' => $newBalance,
                'unit_cost' => isset($data['unit_cost']) && $data['unit_cost'] !== ''
                    ? (float) $data['unit_cost']
                    : $item->unit_cost,
            ]);

            /** @var InventoryTransaction $transaction */
            $transaction = InventoryTransaction::query()->create([
                'farm_id' => $item->farm_id,
                'inventory_item_id' => $item->id,
                'type' => $type,
                'input_quantity' => $inputQuantity,
                'input_unit' => $inputUnit,
                'quantity_base' => $signedBaseDelta,
                'balance_after' => $newBalance,
                'unit_cost' => isset($data['unit_cost']) && $data['unit_cost'] !== ''
                    ? (float) $data['unit_cost']
                    : (float) $item->unit_cost,
                'transaction_date' => $data['transaction_date'],
                'poultry_batch_id' => ! empty($data['poultry_batch_id']) ? (int) $data['poultry_batch_id'] : null,
                'flock_allocation_id' => ! empty($data['flock_allocation_id']) ? (int) $data['flock_allocation_id'] : null,
                'pen_id' => ! empty($data['pen_id']) ? (int) $data['pen_id'] : null,
                'inventory_transfer_id' => ! empty($data['inventory_transfer_id']) ? (int) $data['inventory_transfer_id'] : null,
                'reason' => $data['reason'] ?? null,
                'recorded_by' => $actor->id,
                'approved_by' => $type === InventoryTransactionType::Adjustment ? $actor->id : null,
                'daily_log_uuid' => $data['daily_log_uuid'] ?? null,
            ]);

            return $transaction;
        });
    }
}
