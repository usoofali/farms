<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 * @property int $eggs_per_crate
 * @property string $default_crate_price
 * @property string|null $default_egg_weight_g
 * @property bool $is_saleable
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'code',
    'eggs_per_crate',
    'default_crate_price',
    'default_egg_weight_g',
    'is_saleable',
    'sort_order',
    'is_active',
])]
class EggGrade extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'eggs_per_crate' => 'integer',
            'default_crate_price' => 'decimal:2',
            'default_egg_weight_g' => 'decimal:2',
            'is_saleable' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<EggProduction, $this>
     */
    public function productions(): HasMany
    {
        return $this->hasMany(EggProduction::class);
    }

    /**
     * @return HasMany<EggStockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(EggStockMovement::class);
    }
}
