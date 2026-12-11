<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $inventory_transfer_id
 * @property int $source_inventory_item_id
 * @property int|null $destination_inventory_item_id
 * @property string $quantity_dispatched_base
 * @property string $quantity_received_base
 * @property string|null $discrepancy_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'inventory_transfer_id',
    'source_inventory_item_id',
    'destination_inventory_item_id',
    'quantity_dispatched_base',
    'quantity_received_base',
    'discrepancy_reason',
])]
class InventoryTransferItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_dispatched_base' => 'decimal:3',
            'quantity_received_base' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<InventoryTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryTransfer::class, 'inventory_transfer_id');
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function sourceItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'source_inventory_item_id');
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function destinationItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'destination_inventory_item_id');
    }
}
