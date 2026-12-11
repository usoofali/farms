<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $poultry_batch_id
 * @property int $from_allocation_id
 * @property int $to_allocation_id
 * @property int $from_farm_id
 * @property int|null $from_pen_id
 * @property int $to_farm_id
 * @property int $to_pen_id
 * @property Carbon $transfer_date
 * @property int $quantity
 * @property bool $capacity_override
 * @property string|null $override_reason
 * @property int|null $approved_by
 * @property int $recorded_by
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'poultry_batch_id',
    'from_allocation_id',
    'to_allocation_id',
    'from_farm_id',
    'from_pen_id',
    'to_farm_id',
    'to_pen_id',
    'transfer_date',
    'quantity',
    'capacity_override',
    'override_reason',
    'approved_by',
    'recorded_by',
    'notes',
])]
class BatchTransfer extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'quantity' => 'integer',
            'capacity_override' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PoultryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PoultryBatch::class, 'poultry_batch_id');
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function fromFarm(): BelongsTo
    {
        return $this->belongsTo(Farm::class, 'from_farm_id');
    }

    /**
     * @return BelongsTo<Pen, $this>
     */
    public function fromPen(): BelongsTo
    {
        return $this->belongsTo(Pen::class, 'from_pen_id');
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function toFarm(): BelongsTo
    {
        return $this->belongsTo(Farm::class, 'to_farm_id');
    }

    /**
     * @return BelongsTo<Pen, $this>
     */
    public function toPen(): BelongsTo
    {
        return $this->belongsTo(Pen::class, 'to_pen_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function getAuditFarmId(): ?int
    {
        return $this->to_farm_id;
    }
}
