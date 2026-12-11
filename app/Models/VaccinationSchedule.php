<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $vaccine_name
 * @property int $target_age_days
 * @property string|null $administration_method
 * @property string|null $dosage_notes
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'vaccine_name', 'target_age_days', 'administration_method', 'dosage_notes', 'is_active'])]
class VaccinationSchedule extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_age_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<VaccinationRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(VaccinationRecord::class);
    }
}
