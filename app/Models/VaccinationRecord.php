<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\VaccinationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property int $poultry_batch_id
 * @property int|null $vaccination_schedule_id
 * @property string $vaccine_name
 * @property Carbon $scheduled_date
 * @property Carbon|null $administered_date
 * @property VaccinationStatus $status
 * @property int|null $birds_vaccinated
 * @property int|null $inventory_item_id
 * @property string|null $quantity_used
 * @property string|null $administered_by
 * @property string|null $observations
 * @property int|null $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'poultry_batch_id',
    'vaccination_schedule_id',
    'vaccine_name',
    'scheduled_date',
    'administered_date',
    'status',
    'birds_vaccinated',
    'inventory_item_id',
    'quantity_used',
    'administered_by',
    'observations',
    'recorded_by',
])]
class VaccinationRecord extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'administered_date' => 'date',
            'status' => VaccinationStatus::class,
            'birds_vaccinated' => 'integer',
            'quantity_used' => 'decimal:3',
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
     * @return BelongsTo<VaccinationSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(VaccinationSchedule::class, 'vaccination_schedule_id');
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
