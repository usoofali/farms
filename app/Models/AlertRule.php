<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property AlertType $alert_type
 * @property AlertSeverity $severity
 * @property array<string, mixed> $criteria
 * @property bool $notify_email
 * @property bool $is_active
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'code',
    'name',
    'alert_type',
    'severity',
    'criteria',
    'notify_email',
    'is_active',
    'description',
])]
class AlertRule extends Model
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
            'criteria' => 'array',
            'notify_email' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Alert, $this>
     */
    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }
}
