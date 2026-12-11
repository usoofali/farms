<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\PaymentStatus;
use App\Enums\SaleStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $invoice_number
 * @property int $farm_id
 * @property int $customer_id
 * @property int|null $egg_booking_id
 * @property Carbon $sale_date
 * @property string $subtotal
 * @property string $discount_amount
 * @property string $total_amount
 * @property string $amount_paid
 * @property string $balance_due
 * @property PaymentStatus $payment_status
 * @property SaleStatus $status
 * @property bool $reservation_override
 * @property string|null $reservation_override_reason
 * @property string|null $notes
 * @property int $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'invoice_number',
    'farm_id',
    'customer_id',
    'egg_booking_id',
    'sale_date',
    'subtotal',
    'discount_amount',
    'total_amount',
    'amount_paid',
    'balance_due',
    'payment_status',
    'status',
    'reservation_override',
    'reservation_override_reason',
    'notes',
    'recorded_by',
])]
class Sale extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'payment_status' => PaymentStatus::class,
            'status' => SaleStatus::class,
            'reservation_override' => 'boolean',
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
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<EggBooking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(EggBooking::class, 'egg_booking_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * @return HasMany<SalePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /**
     * @return HasMany<SaleReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }
}
