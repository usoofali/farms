<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\BookingDepositType;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $booking_reference
 * @property int|null $farm_id
 * @property BookingScope $fulfillment_scope
 * @property int $customer_id
 * @property int|null $egg_grade_id
 * @property int $crates_ordered
 * @property int $crates_fulfilled
 * @property int $crates_remaining
 * @property string|null $agreed_crate_price
 * @property int $queue_position
 * @property Carbon $projected_ready_date
 * @property Carbon $safe_promised_date
 * @property Carbon $promised_date
 * @property BookingStatus $status
 * @property bool $is_at_risk
 * @property string|null $notes
 * @property int $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'booking_reference',
    'farm_id',
    'fulfillment_scope',
    'customer_id',
    'egg_grade_id',
    'crates_ordered',
    'crates_fulfilled',
    'crates_remaining',
    'agreed_crate_price',
    'queue_position',
    'projected_ready_date',
    'safe_promised_date',
    'promised_date',
    'status',
    'is_at_risk',
    'notes',
    'recorded_by',
])]
class EggBooking extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fulfillment_scope' => BookingScope::class,
            'status' => BookingStatus::class,
            'crates_ordered' => 'integer',
            'crates_fulfilled' => 'integer',
            'crates_remaining' => 'integer',
            'agreed_crate_price' => 'decimal:2',
            'queue_position' => 'integer',
            'projected_ready_date' => 'date',
            'safe_promised_date' => 'date',
            'promised_date' => 'date',
            'is_at_risk' => 'boolean',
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

    /**
     * @return HasMany<EggBookingFulfillment, $this>
     */
    public function fulfillments(): HasMany
    {
        return $this->hasMany(EggBookingFulfillment::class);
    }

    /**
     * @return HasMany<EggBookingDeposit, $this>
     */
    public function deposits(): HasMany
    {
        return $this->hasMany(EggBookingDeposit::class);
    }

    /**
     * Remaining unapplied advance deposit balance for this booking.
     */
    public function availableDepositCredit(): float
    {
        $paid = (float) $this->deposits()->where('type', BookingDepositType::Deposit->value)->sum('amount');
        $applied = (float) $this->deposits()->where('type', BookingDepositType::AppliedToSale->value)->sum('amount');
        $refunded = (float) $this->deposits()->where('type', BookingDepositType::Refund->value)->sum('amount');

        return max(0.0, round($paid - $applied - $refunded, 2));
    }
}
