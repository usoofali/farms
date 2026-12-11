<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $reference
 * @property int $farm_id
 * @property int $supplier_id
 * @property Carbon $purchase_date
 * @property string|null $invoice_number
 * @property string $total_amount
 * @property string $amount_paid
 * @property string $balance_due
 * @property PaymentStatus $payment_status
 * @property string|null $notes
 * @property int $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'reference',
    'farm_id',
    'supplier_id',
    'purchase_date',
    'invoice_number',
    'total_amount',
    'amount_paid',
    'balance_due',
    'payment_status',
    'notes',
    'recorded_by',
])]
class Procurement extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'total_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'payment_status' => PaymentStatus::class,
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
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return HasMany<ProcurementItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ProcurementItem::class);
    }

    /**
     * @return HasMany<ProcurementPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(ProcurementPayment::class);
    }
}
