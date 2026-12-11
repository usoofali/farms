<?php

namespace App\Models;

use App\Enums\InventoryTransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property int $inventory_item_id
 * @property InventoryTransactionType $type
 * @property string $input_quantity
 * @property string $input_unit
 * @property string $quantity_base
 * @property string $balance_after
 * @property string $unit_cost
 * @property Carbon $transaction_date
 * @property int|null $poultry_batch_id
 * @property int|null $flock_allocation_id
 * @property int|null $pen_id
 * @property int|null $inventory_transfer_id
 * @property string|null $reason
 * @property int $recorded_by
 * @property int|null $approved_by
 * @property string|null $daily_log_uuid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'inventory_item_id',
    'type',
    'input_quantity',
    'input_unit',
    'quantity_base',
    'balance_after',
    'unit_cost',
    'transaction_date',
    'poultry_batch_id',
    'flock_allocation_id',
    'pen_id',
    'inventory_transfer_id',
    'reason',
    'recorded_by',
    'approved_by',
    'daily_log_uuid',
])]
class InventoryTransaction extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InventoryTransactionType::class,
            'input_quantity' => 'decimal:3',
            'quantity_base' => 'decimal:3',
            'balance_after' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'transaction_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /**
     * @return BelongsTo<PoultryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PoultryBatch::class, 'poultry_batch_id');
    }

    /**
     * @return BelongsTo<Pen, $this>
     */
    public function pen(): BelongsTo
    {
        return $this->belongsTo(Pen::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
