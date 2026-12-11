<?php

namespace App\Models;

use App\Enums\SaleProductType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $sale_id
 * @property SaleProductType $product_type
 * @property int|null $egg_grade_id
 * @property int|null $poultry_batch_id
 * @property string $description
 * @property string $unit
 * @property string $quantity
 * @property int|null $quantity_eggs
 * @property string $unit_price
 * @property string $line_total
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'sale_id',
    'product_type',
    'egg_grade_id',
    'poultry_batch_id',
    'description',
    'unit',
    'quantity',
    'quantity_eggs',
    'unit_price',
    'line_total',
])]
class SaleItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_type' => SaleProductType::class,
            'quantity' => 'decimal:2',
            'quantity_eggs' => 'integer',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<EggGrade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(EggGrade::class, 'egg_grade_id');
    }

    /**
     * @return BelongsTo<PoultryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PoultryBatch::class, 'poultry_batch_id');
    }

    /**
     * @return HasMany<SaleReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }
}
