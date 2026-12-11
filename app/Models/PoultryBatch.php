<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\AllocationStatus;
use App\Enums\BatchStage;
use Database\Factories\PoultryBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $batch_code
 * @property int $origin_farm_id
 * @property int|null $supplier_id
 * @property string|null $breed
 * @property Carbon $hatch_date
 * @property Carbon $arrival_date
 * @property int|null $ordered_quantity
 * @property int $initial_quantity
 * @property int $current_population
 * @property string $unit_cost
 * @property string $total_cost
 * @property string|null $quantity_variance_reason
 * @property Carbon $brooding_start_date
 * @property Carbon|null $expected_transfer_date
 * @property BatchStage $stage
 * @property string|null $arrival_notes
 * @property int $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'batch_code',
    'origin_farm_id',
    'supplier_id',
    'breed',
    'hatch_date',
    'arrival_date',
    'ordered_quantity',
    'initial_quantity',
    'current_population',
    'unit_cost',
    'total_cost',
    'quantity_variance_reason',
    'brooding_start_date',
    'expected_transfer_date',
    'stage',
    'arrival_notes',
    'recorded_by',
])]
class PoultryBatch extends Model
{
    /** @use HasFactory<PoultryBatchFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hatch_date' => 'date',
            'arrival_date' => 'date',
            'brooding_start_date' => 'date',
            'expected_transfer_date' => 'date',
            'stage' => BatchStage::class,
            'ordered_quantity' => 'integer',
            'initial_quantity' => 'integer',
            'current_population' => 'integer',
            'unit_cost' => 'decimal:2',
            'total_cost' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function originFarm(): BelongsTo
    {
        return $this->belongsTo(Farm::class, 'origin_farm_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return HasMany<ProductionCycle, $this>
     */
    public function cycles(): HasMany
    {
        return $this->hasMany(ProductionCycle::class);
    }

    /**
     * @return HasMany<FlockAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(FlockAllocation::class);
    }

    /**
     * @return HasMany<FlockAllocation, $this>
     */
    public function activeAllocations(): HasMany
    {
        return $this->hasMany(FlockAllocation::class)
            ->where('status', AllocationStatus::Active->value);
    }

    /**
     * @return HasMany<BatchTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(BatchTransfer::class);
    }

    /**
     * @return HasMany<BroodingLog, $this>
     */
    public function broodingLogs(): HasMany
    {
        return $this->hasMany(BroodingLog::class);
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

    /**
     * Scope batches visible to the user (origin farm or any physical allocation farm).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAccessibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllFarmsAccess()) {
            return $query;
        }

        $farmIds = $user->accessibleFarmIds();

        return $query->where(function (Builder $sub) use ($farmIds): void {
            $sub->whereIn('origin_farm_id', $farmIds)
                ->orWhereHas('allocations', fn (Builder $alloc) => $alloc->whereIn('farm_id', $farmIds));
        });
    }

    /**
     * Check whether the user can access this batch via origin or active/historical allocation.
     */
    public function isAccessibleTo(User $user): bool
    {
        if ($user->hasAllFarmsAccess() || $user->canAccessFarm($this->origin_farm_id)) {
            return true;
        }

        $farmIds = $user->accessibleFarmIds();

        return $this->allocations()->whereIn('farm_id', $farmIds)->exists();
    }

    /**
     * Current flock age in days from hatch_date.
     */
    public function ageInDays(): int
    {
        return max(0, (int) $this->hatch_date->startOfDay()->diffInDays(now()->startOfDay(), false));
    }

    /**
     * Current flock age in completed weeks.
     */
    public function ageInWeeks(): int
    {
        return intdiv($this->ageInDays(), 7);
    }

    /**
     * Human-readable age string (e.g., "18w 3d").
     */
    public function ageLabel(): string
    {
        $days = $this->ageInDays();

        return sprintf('%dw %dd', intdiv($days, 7), $days % 7);
    }

    public function getAuditFarmId(): ?int
    {
        return $this->origin_farm_id;
    }
}
