<?php

namespace App\Models;

use App\Enums\BookingDepositType;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $egg_booking_id
 * @property int|null $sale_id
 * @property BookingDepositType $type
 * @property string $amount
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property string|null $notes
 * @property int $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'egg_booking_id',
    'sale_id',
    'type',
    'amount',
    'method',
    'reference',
    'notes',
    'recorded_by',
])]
class EggBookingDeposit extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BookingDepositType::class,
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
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
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
