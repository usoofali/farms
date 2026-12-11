<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\DisposalMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property int|null $pen_id
 * @property int $poultry_batch_id
 * @property int $flock_allocation_id
 * @property Carbon $disposal_date
 * @property DisposalMethod $method
 * @property int $quantity
 * @property string|null $unit_price
 * @property string|null $total_amount
 * @property int|null $customer_id
 * @property string $reason
 * @property int $recorded_by
 * @property int|null $approved_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'pen_id',
    'poultry_batch_id',
    'flock_allocation_id',
    'disposal_date',
    'method',
    'quantity',
    'unit_price',
    'total_amount',
    'customer_id',
    'reason',
    'recorded_by',
    'approved_by',
])]
class FlockDisposal extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'disposal_date' => 'date',
            'method' => DisposalMethod::class,
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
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
     * @return BelongsTo<Pen, $this>
     */
    public function pen(): BelongsTo
    {
        return $this->belongsTo(Pen::class);
    }

    /**
     * @return BelongsTo<PoultryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PoultryBatch::class, 'poultry_batch_id');
    }

    /**
     * @return BelongsTo<FlockAllocation, $this>
     */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(FlockAllocation::class, 'flock_allocation_id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
