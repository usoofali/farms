<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property int $pen_id
 * @property int $poultry_batch_id
 * @property int $flock_allocation_id
 * @property Carbon $production_date
 * @property int $egg_grade_id
 * @property int $quantity_eggs
 * @property string|null $measured_egg_mass_kg
 * @property string|null $notes
 * @property int $recorded_by
 * @property string|null $daily_log_uuid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'pen_id',
    'poultry_batch_id',
    'flock_allocation_id',
    'production_date',
    'egg_grade_id',
    'quantity_eggs',
    'measured_egg_mass_kg',
    'notes',
    'recorded_by',
    'daily_log_uuid',
])]
class EggProduction extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'production_date' => 'date',
            'quantity_eggs' => 'integer',
            'measured_egg_mass_kg' => 'decimal:3',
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
     * @return BelongsTo<EggGrade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(EggGrade::class, 'egg_grade_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
