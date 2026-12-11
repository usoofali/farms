<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\InventoryTransferStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $transfer_reference
 * @property int $from_farm_id
 * @property int $to_farm_id
 * @property Carbon $transfer_date
 * @property InventoryTransferStatus $status
 * @property int $dispatched_by
 * @property int|null $received_by
 * @property Carbon|null $received_at
 * @property string|null $notes
 * @property string|null $discrepancy_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'transfer_reference',
    'from_farm_id',
    'to_farm_id',
    'transfer_date',
    'status',
    'dispatched_by',
    'received_by',
    'received_at',
    'notes',
    'discrepancy_notes',
])]
class InventoryTransfer extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'received_at' => 'datetime',
            'status' => InventoryTransferStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function fromFarm(): BelongsTo
    {
        return $this->belongsTo(Farm::class, 'from_farm_id');
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function toFarm(): BelongsTo
    {
        return $this->belongsTo(Farm::class, 'to_farm_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<InventoryTransferItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryTransferItem::class);
    }

    public function getAuditFarmId(): ?int
    {
        return $this->from_farm_id;
    }
}
