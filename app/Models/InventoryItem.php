<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\FeedStage;
use App\Enums\InventoryCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property string $sku
 * @property string $name
 * @property InventoryCategory $category
 * @property FeedStage|null $feed_stage
 * @property string $base_unit
 * @property string $default_pack_unit
 * @property string|null $pack_weight_kg
 * @property string $current_stock
 * @property string $reorder_level
 * @property string $unit_cost
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'sku',
    'name',
    'category',
    'feed_stage',
    'base_unit',
    'default_pack_unit',
    'pack_weight_kg',
    'current_stock',
    'reorder_level',
    'unit_cost',
    'is_active',
])]
class InventoryItem extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => InventoryCategory::class,
            'feed_stage' => FeedStage::class,
            'pack_weight_kg' => 'decimal:3',
            'current_stock' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'is_active' => 'boolean',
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
     * @return HasMany<InventoryTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    /**
     * Convert an input quantity + unit into canonical base units (e.g. kg for feed).
     */
    public function convertToBaseQuantity(float $quantity, string $unit): float
    {
        $normalized = strtolower(trim($unit));

        if ($normalized === strtolower($this->base_unit)) {
            return round($quantity, 3);
        }

        return match ($normalized) {
            'bag_25kg' => round($quantity * 25.0, 3),
            'bag_50kg' => round($quantity * 50.0, 3),
            'bag', 'pack' => round($quantity * max(1.0, (float) ($this->pack_weight_kg ?? 1.0)), 3),
            default => round($quantity, 3),
        };
    }

    public function isLowStock(): bool
    {
        return (float) $this->current_stock <= (float) $this->reorder_level;
    }
}
