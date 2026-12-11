<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\HealthRecordType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property int $poultry_batch_id
 * @property int|null $pen_id
 * @property int|null $flock_allocation_id
 * @property Carbon $record_date
 * @property HealthRecordType $type
 * @property string $title
 * @property string|null $medication_name
 * @property string|null $dosage
 * @property string $cost
 * @property string|null $vet_name
 * @property string|null $notes
 * @property int $recorded_by
 * @property string|null $daily_log_uuid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'poultry_batch_id',
    'pen_id',
    'flock_allocation_id',
    'record_date',
    'type',
    'title',
    'medication_name',
    'dosage',
    'cost',
    'vet_name',
    'notes',
    'recorded_by',
    'daily_log_uuid',
])]
class HealthRecord extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'record_date' => 'date',
            'type' => HealthRecordType::class,
            'cost' => 'decimal:2',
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
     * @return BelongsTo<PoultryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PoultryBatch::class, 'poultry_batch_id');
    }

    /**
     * @return BelongsTo<Pen, $this>
     */
    public function pen(): BelongsTo
    {
        return $this->belongsTo(Pen::class);
    }

    /**
     * @return BelongsTo<FlockAllocation, $this>
     */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(FlockAllocation::class, 'flock_allocation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
