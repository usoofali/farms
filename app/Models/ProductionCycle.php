<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\ProductionCycleStatus;
use Database\Factories\ProductionCycleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $cycle_code
 * @property int $farm_id
 * @property int $poultry_batch_id
 * @property Carbon $start_date
 * @property Carbon|null $laying_start_date
 * @property Carbon|null $end_date
 * @property ProductionCycleStatus $status
 * @property string|null $closure_notes
 * @property int|null $closed_by
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'cycle_code',
    'farm_id',
    'poultry_batch_id',
    'start_date',
    'laying_start_date',
    'end_date',
    'status',
    'closure_notes',
    'closed_by',
    'closed_at',
])]
class ProductionCycle extends Model
{
    /** @use HasFactory<ProductionCycleFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'laying_start_date' => 'date',
            'end_date' => 'date',
            'closed_at' => 'datetime',
            'status' => ProductionCycleStatus::class,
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
     * @return BelongsTo<PoultryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PoultryBatch::class, 'poultry_batch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<FlockAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(FlockAllocation::class);
    }
}
