<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\AlertSeverity;
use App\Enums\AlertStatus;
use App\Enums\AlertType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $alert_rule_id
 * @property int|null $farm_id
 * @property AlertType $alert_type
 * @property AlertSeverity $severity
 * @property AlertStatus $status
 * @property string $title
 * @property string $message
 * @property string $dedupe_key
 * @property string|null $related_type
 * @property int|null $related_id
 * @property Carbon $triggered_at
 * @property int|null $acknowledged_by
 * @property Carbon|null $acknowledged_at
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property string|null $resolution_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'alert_rule_id',
    'farm_id',
    'alert_type',
    'severity',
    'status',
    'title',
    'message',
    'dedupe_key',
    'related_type',
    'related_id',
    'triggered_at',
    'acknowledged_by',
    'acknowledged_at',
    'resolved_by',
    'resolved_at',
    'resolution_notes',
])]
class Alert extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'alert_type' => AlertType::class,
            'severity' => AlertSeverity::class,
            'status' => AlertStatus::class,
            'triggered_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AlertRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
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
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
