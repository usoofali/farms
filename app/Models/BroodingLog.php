<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $poultry_batch_id
 * @property Carbon $log_date
 * @property string $observation
 * @property string|null $temperature_notes
 * @property int $recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['poultry_batch_id', 'log_date', 'observation', 'temperature_notes', 'recorded_by'])]
class BroodingLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'log_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<PoultryBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PoultryBatch::class, 'poultry_batch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
