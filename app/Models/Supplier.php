<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\SupplierCategory;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $contact_person
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property SupplierCategory $category
 * @property bool $is_active
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'contact_person', 'phone', 'email', 'address', 'category', 'is_active', 'notes'])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => SupplierCategory::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PoultryBatch, $this>
     */
    public function poultryBatches(): HasMany
    {
        return $this->hasMany(PoultryBatch::class);
    }

    /**
     * @return HasMany<Procurement, $this>
     */
    public function procurements(): HasMany
    {
        return $this->hasMany(Procurement::class);
    }
}
