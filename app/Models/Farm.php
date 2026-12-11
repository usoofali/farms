<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\FarmStatus;
use Database\Factories\FarmFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $location
 * @property string|null $address
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $phone
 * @property FarmStatus $status
 * @property int|null $established_year
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'name', 'location', 'address', 'latitude', 'longitude', 'phone', 'status', 'established_year', 'notes'])]
class Farm extends Model
{
    /** @use HasFactory<FarmFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FarmStatus::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'established_year' => 'integer',
        ];
    }

    /**
     * @return HasMany<Pen, $this>
     */
    public function pens(): HasMany
    {
        return $this->hasMany(Pen::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'farm_user')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    /**
     * Scope query to farms accessible by the given user.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAccessibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAllFarmsAccess()) {
            return $query;
        }

        return $query->whereIn('id', $user->accessibleFarmIds());
    }
}
