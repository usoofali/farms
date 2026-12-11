<?php

namespace App\Actions\Inventory;

use App\Enums\InventoryTransactionType;
use App\Enums\InventoryTransferStatus;
use App\Enums\PermissionName;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferItem;
use App\Models\User;
use App\Notifications\SystemEventNotification;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispatchInventoryTransferAction
{
    public function __construct(
        private RecordInventoryTransactionAction $recordTransaction,
        private FarmNotificationService $notifier,
    ) {}

    /**
     * Dispatch stock from one farm store to another farm (e.g. Gusau -> Anka).
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): InventoryTransfer
    {
        /** @var InventoryTransfer $transfer */
        $transfer = DB::transaction(function () use ($data, $actor): InventoryTransfer {
            $fromFarmId = (int) $data['from_farm_id'];
            $toFarmId = (int) $data['to_farm_id'];

            if ($fromFarmId === $toFarmId) {
                throw ValidationException::withMessages([
                    'to_farm_id' => 'Destination farm must be different from the sending farm.',
                ]);
            }

            /** @var Farm $fromFarm */
            $fromFarm = Farm::query()->findOrFail($fromFarmId);
            Farm::query()->findOrFail($toFarmId);

            $reference = sprintf(
                'TRF-%s-%s-%04d',
                strtoupper($fromFarm->code),
                now()->format('Ymd'),
                InventoryTransfer::query()->count() + 1,
            );

            while (InventoryTransfer::query()->where('transfer_reference', $reference)->exists()) {
                $reference = sprintf('TRF-%s-%s-%04d', strtoupper($fromFarm->code), now()->format('Ymd'), random_int(1000, 9999));
            }

            /** @var InventoryTransfer $transfer */
            $transfer = InventoryTransfer::query()->create([
                'transfer_reference' => $reference,
                'from_farm_id' => $fromFarmId,
                'to_farm_id' => $toFarmId,
                'transfer_date' => $data['transfer_date'],
                'status' => InventoryTransferStatus::Dispatched,
                'dispatched_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ]);

            /** @var list<array<string, mixed>> $items */
            $items = $data['items'];

            foreach ($items as $line) {
                /** @var InventoryItem $sourceItem */
                $sourceItem = InventoryItem::query()
                    ->whereKey((int) $line['inventory_item_id'])
                    ->where('farm_id', $fromFarmId)
                    ->firstOrFail();

                $inputQty = (float) $line['quantity'];
                $inputUnit = (string) ($line['unit'] ?? $sourceItem->base_unit);
                $baseQty = $sourceItem->convertToBaseQuantity($inputQty, $inputUnit);

                $this->recordTransaction->execute([
                    'inventory_item_id' => $sourceItem->id,
                    'type' => InventoryTransactionType::TransferOut->value,
                    'input_quantity' => $inputQty,
                    'input_unit' => $inputUnit,
                    'transaction_date' => $data['transfer_date'],
                    'inventory_transfer_id' => $transfer->id,
                    'reason' => "Dispatched to farm #{$toFarmId} ({$reference})",
                ], $actor);

                InventoryTransferItem::query()->create([
                    'inventory_transfer_id' => $transfer->id,
                    'source_inventory_item_id' => $sourceItem->id,
                    'quantity_dispatched_base' => $baseQty,
                    'quantity_received_base' => 0,
                ]);
            }

            return $transfer->fresh(['items.sourceItem', 'fromFarm', 'toFarm']) ?? $transfer;
        });

        $this->notifier->notifyFarmUsers(
            farmId: $transfer->to_farm_id,
            permission: PermissionName::InventoryReceive->value,
            notification: new SystemEventNotification(
                category: 'Incoming Stock Transfer',
                title: "Stock sent from {$transfer->fromFarm->name} ({$transfer->transfer_reference})",
                message: "{$actor->name} dispatched {$transfer->items->count()} item(s) to {$transfer->toFarm->name}. Confirm receipt once items arrive.",
                actionUrl: '/inventory/transfers',
                actionLabel: 'Receive Transfer',
                farmName: $transfer->toFarm->name,
                severity: 'info',
            ),
            excludeUserId: $actor->id,
        );

        return $transfer;
    }
}
