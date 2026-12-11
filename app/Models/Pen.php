<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\AllocationStatus;
use App\Enums\PenStatus;
use App\Enums\PenType;
use Database\Factories\PenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property string $code
 * @property string $name
 * @property PenType $type
 * @property int $capacity
 * @property int $current_population
 * @property PenStatus $status
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['farm_id', 'code', 'name', 'type', 'capacity', 'current_population', 'status', 'notes'])]
class Pen extends Model
{
    /** @use HasFactory<PenFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PenType::class,
            'status' => PenStatus::class,
            'capacity' => 'integer',
            'current_population' => 'integer',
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
     * @return HasMany<FlockAllocation, $this>
     */
    public function activeAllocations(): HasMany
    {
        return $this->hasMany(FlockAllocation::class)
            ->where('status', AllocationStatus::Active->value);
    }

    /**
     * Remaining bird slots before reaching configured pen capacity.
     */
    public function availableCapacity(): int
    {
        return max(0, $this->capacity - $this->current_population);
    }

    /**
     * Current occupancy percentage rounded to 1 decimal place.
     */
    public function occupancyPercent(): float
    {
        if ($this->capacity <= 0) {
            return 0.0;
        }

        return round(($this->current_population / $this->capacity) * 100, 1);
    }

    /**
     * Resolve the farm ID for audit logging.
     */
    public function getAuditFarmId(): ?int
    {
        return $this->farm_id;
    }
}
