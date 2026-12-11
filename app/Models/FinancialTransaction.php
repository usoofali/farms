<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\FinancialTransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $financial_account_id
 * @property int|null $farm_id
 * @property string $reference
 * @property Carbon $transaction_date
 * @property FinancialTransactionType $type
 * @property string $amount
 * @property string $balance_after
 * @property string $category
 * @property string $description
 * @property string|null $related_type
 * @property int|null $related_id
 * @property int $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'financial_account_id',
    'farm_id',
    'reference',
    'transaction_date',
    'type',
    'amount',
    'balance_after',
    'category',
    'description',
    'related_type',
    'related_id',
    'recorded_by',
])]
class FinancialTransaction extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'type' => FinancialTransactionType::class,
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    /**
     * @return BelongsTo<Farm, $this>
     */
    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
