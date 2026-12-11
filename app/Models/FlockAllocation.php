<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\AllocationStatus;
use Database\Factories\FlockAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $poultry_batch_id
 * @property int $production_cycle_id
 * @property int $farm_id
 * @property int|null $pen_id
 * @property int $initial_quantity
 * @property int $current_population
 * @property Carbon $allocated_at
 * @property AllocationStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'poultry_batch_id',
    'production_cycle_id',
    'farm_id',
    'pen_id',
    'initial_quantity',
    'current_population',
    'allocated_at',
    'status',
])]
class FlockAllocation extends Model
{
    /** @use HasFactory<FlockAllocationFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'initial_quantity' => 'integer',
            'current_population' => 'integer',
            'allocated_at' => 'date',
            'status' => AllocationStatus::class,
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
     * @return BelongsTo<ProductionCycle, $this>
     */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ProductionCycle::class, 'production_cycle_id');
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
     * @return HasMany<MortalityRecord, $this>
     */
    public function mortalityRecords(): HasMany
    {
        return $this->hasMany(MortalityRecord::class);
    }

    /**
     * @return HasMany<FlockDisposal, $this>
     */
    public function disposals(): HasMany
    {
        return $this->hasMany(FlockDisposal::class);
    }
}
