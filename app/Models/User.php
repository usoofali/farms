<?php

namespace App\Models;

use App\Enums\PermissionName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $job_title
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property Carbon|null $deactivated_at
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'phone', 'job_title', 'is_active', 'last_login_at', 'deactivated_at', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * Farms explicitly assigned to this user.
     *
     * @return BelongsToMany<Farm, $this>
     */
    public function farms(): BelongsToMany
    {
        return $this->belongsToMany(Farm::class, 'farm_user')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    /**
     * Determine whether the user can view all farms without explicit assignment.
     */
    public function hasAllFarmsAccess(): bool
    {
        return $this->can(PermissionName::FarmsViewAll->value);
    }

    /**
     * Get all farm IDs accessible to this user.
     *
     * @return list<int>
     */
    public function accessibleFarmIds(): array
    {
        if ($this->hasAllFarmsAccess()) {
            /** @var list<int> $ids */
            $ids = Farm::query()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

            return $ids;
        }

        /** @var list<int> $ids */
        $ids = $this->farms()->pluck('farms.id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

        return $ids;
    }

    /**
     * Determine whether the user can access a given farm ID.
     */
    public function canAccessFarm(int $farmId): bool
    {
        if ($this->hasAllFarmsAccess()) {
            return true;
        }

        return $this->farms()->where('farms.id', $farmId)->exists();
    }

    /**
     * Determine whether the user account is currently active.
     */
    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }
}
