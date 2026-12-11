<?php

namespace App\Models;

use App\Enums\EggStockMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property int $egg_grade_id
 * @property Carbon $movement_date
 * @property EggStockMovementType $type
 * @property int $quantity_eggs
 * @property int $balance_after_eggs
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string|null $reason
 * @property int $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'egg_grade_id',
    'movement_date',
    'type',
    'quantity_eggs',
    'balance_after_eggs',
    'reference_type',
    'reference_id',
    'reason',
    'recorded_by',
])]
class EggStockMovement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'movement_date' => 'date',
            'type' => EggStockMovementType::class,
            'quantity_eggs' => 'integer',
            'balance_after_eggs' => 'integer',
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
