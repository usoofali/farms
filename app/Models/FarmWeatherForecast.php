<?php

namespace App\Models;

use App\Enums\WeatherStressLevel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property Carbon $forecast_date
 * @property string $temp_max_c
 * @property string $temp_min_c
 * @property string $humidity_max_pct
 * @property string $precipitation_mm
 * @property string $wind_speed_max_kmh
 * @property string $thi_max
 * @property WeatherStressLevel $stress_level
 * @property string $advisory_summary
 * @property string $provider
 * @property Carbon $fetched_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'forecast_date',
    'temp_max_c',
    'temp_min_c',
    'humidity_max_pct',
    'precipitation_mm',
    'wind_speed_max_kmh',
    'thi_max',
    'stress_level',
    'advisory_summary',
    'provider',
    'fetched_at',
])]
class FarmWeatherForecast extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'forecast_date' => 'date',
            'temp_max_c' => 'decimal:2',
            'temp_min_c' => 'decimal:2',
            'humidity_max_pct' => 'decimal:2',
            'precipitation_mm' => 'decimal:2',
            'wind_speed_max_kmh' => 'decimal:2',
            'thi_max' => 'decimal:2',
            'stress_level' => WeatherStressLevel::class,
            'fetched_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }
}
