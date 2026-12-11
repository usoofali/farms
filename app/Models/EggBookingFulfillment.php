<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $egg_booking_id
 * @property int $sale_id
 * @property int $farm_id
 * @property int $egg_grade_id
 * @property int $crates_fulfilled
 * @property int $eggs_fulfilled
 * @property Carbon $fulfilled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'egg_booking_id',
    'sale_id',
    'farm_id',
    'egg_grade_id',
    'crates_fulfilled',
    'eggs_fulfilled',
    'fulfilled_at',
])]
class EggBookingFulfillment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'crates_fulfilled' => 'integer',
            'eggs_fulfilled' => 'integer',
            'fulfilled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<EggBooking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(EggBooking::class, 'egg_booking_id');
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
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
}
