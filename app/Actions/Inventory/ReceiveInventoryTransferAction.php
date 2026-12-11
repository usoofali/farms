<?php

namespace App\Actions\Inventory;

use App\Enums\InventoryTransactionType;
use App\Enums\InventoryTransferStatus;
use App\Enums\PermissionName;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferItem;
use App\Models\User;
use App\Notifications\SystemEventNotification;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceiveInventoryTransferAction
{
    public function __construct(
        private RecordInventoryTransactionAction $recordTransaction,
        private FarmNotificationService $notifier,
    ) {}

    /**
     * Confirm receipt of an inter-farm stock transfer, capturing any transit shortages.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(InventoryTransfer $transfer, array $data, User $actor): InventoryTransfer
    {
        /** @var InventoryTransfer $completed */
        $completed = DB::transaction(function () use ($transfer, $data, $actor): InventoryTransfer {
            /** @var InventoryTransfer $lockedTransfer */
            $lockedTransfer = InventoryTransfer::query()
                ->with('items.sourceItem')
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransfer->status !== InventoryTransferStatus::Dispatched) {
                throw ValidationException::withMessages([
                    'transfer' => 'This stock transfer has already been received or cancelled.',
                ]);
            }

            /** @var array<int, array<string, mixed>> $receivedLines */
            $receivedLines = [];
            foreach ($data['items'] as $entry) {
                $receivedLines[(int) $entry['id']] = $entry;
            }
            $hasDiscrepancy = false;

            foreach ($lockedTransfer->items as $itemLine) {
                /** @var InventoryTransferItem $itemLine */
                $lineInput = $receivedLines[$itemLine->id] ?? null;

                if ($lineInput === null) {
                    throw ValidationException::withMessages([
                        'items' => 'Please enter received quantities for all transfer items.',
                    ]);
                }

                $receivedBase = round((float) $lineInput['quantity_received_base'], 3);
                $dispatchedBase = (float) $itemLine->quantity_dispatched_base;

                if ($receivedBase < 0 || $receivedBase > $dispatchedBase) {
                    throw ValidationException::withMessages([
                        'items' => "Received quantity cannot exceed dispatched quantity ({$dispatchedBase}).",
                    ]);
                }

                if ($receivedBase < $dispatchedBase) {
                    $hasDiscrepancy = true;
                    if (empty($lineInput['discrepancy_reason'])) {
                        throw ValidationException::withMessages([
                            'items' => 'Please note why fewer items were received than sent.',
                        ]);
                    }
                }

                $source = $itemLine->sourceItem;

                /** @var InventoryItem $destItem */
                $destItem = InventoryItem::query()->firstOrCreate(
                    [
                        'farm_id' => $lockedTransfer->to_farm_id,
                        'sku' => $source->sku,
                    ],
                    [
                        'name' => $source->name,
                        'category' => $source->category,
                        'feed_stage' => $source->feed_stage,
                        'base_unit' => $source->base_unit,
                        'default_pack_unit' => $source->default_pack_unit,
                        'pack_weight_kg' => $source->pack_weight_kg,
                        'current_stock' => 0,
                        'reorder_level' => $source->reorder_level,
                        'unit_cost' => $source->unit_cost,
                        'is_active' => true,
                    ],
                );

                if ($receivedBase > 0) {
                    $this->recordTransaction->execute([
                        'inventory_item_id' => $destItem->id,
                        'type' => InventoryTransactionType::TransferIn->value,
                        'input_quantity' => $receivedBase,
                        'input_unit' => $destItem->base_unit,
                        'transaction_date' => $data['received_date'] ?? now()->toDateString(),
                        'inventory_transfer_id' => $lockedTransfer->id,
                        'reason' => "Received transfer {$lockedTransfer->transfer_reference}",
                    ], $actor);
                }

                $itemLine->update([
                    'destination_inventory_item_id' => $destItem->id,
                    'quantity_received_base' => $receivedBase,
                    'discrepancy_reason' => $lineInput['discrepancy_reason'] ?? null,
                ]);
            }

            $lockedTransfer->update([
                'status' => $hasDiscrepancy
                    ? InventoryTransferStatus::PartiallyReceived
                    : InventoryTransferStatus::Received,
                'received_by' => $actor->id,
                'received_at' => now(),
                'discrepancy_notes' => $data['discrepancy_notes'] ?? null,
            ]);

            return $lockedTransfer->fresh(['items.sourceItem', 'items.destinationItem', 'fromFarm', 'toFarm']) ?? $lockedTransfer;
        });

        if ($completed->status === InventoryTransferStatus::PartiallyReceived) {
            $note = $completed->discrepancy_notes ? " Notes: {$completed->discrepancy_notes}" : '';

            $this->notifier->notifyFarmUsers(
                farmId: $completed->from_farm_id,
                permission: PermissionName::InventoryTransfer->value,
                notification: new SystemEventNotification(
                    category: 'Stock Transfer Shortage',
                    title: "Shortage reported on transfer {$completed->transfer_reference}",
                    message: "{$completed->toFarm->name} received fewer items than dispatched by {$completed->fromFarm->name}.{$note}",
                    actionUrl: '/inventory/transfers',
                    actionLabel: 'Inspect Transfer',
                    farmName: $completed->fromFarm->name,
                    severity: 'warning',
                ),
                excludeUserId: $actor->id,
            );
        }

        return $completed;
    }
}
