<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\SaleReturnCondition;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $sale_id
 * @property int $sale_item_id
 * @property Carbon $return_date
 * @property string $quantity
 * @property int|null $quantity_eggs
 * @property SaleReturnCondition $condition
 * @property string $refund_amount
 * @property string $reason
 * @property int $recorded_by
 * @property int|null $approved_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'sale_id',
    'sale_item_id',
    'return_date',
    'quantity',
    'quantity_eggs',
    'condition',
    'refund_amount',
    'reason',
    'recorded_by',
    'approved_by',
])]
class SaleReturn extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'return_date' => 'date',
            'quantity' => 'decimal:2',
            'quantity_eggs' => 'integer',
            'condition' => SaleReturnCondition::class,
            'refund_amount' => 'decimal:2',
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
     * @return BelongsTo<SaleItem, $this>
     */
    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
