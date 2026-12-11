<?php

namespace App\Concerns;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            app(AuditLogger::class)->log(
                action: 'created',
                auditable: $model,
                oldValues: null,
                newValues: $model->attributesToArray(),
            );
        });

        static::updated(function (Model $model): void {
            $changes = $model->getChanges();
            unset($changes['updated_at']);

            if ($changes === []) {
                return;
            }

            $oldValues = [];

            foreach (array_keys($changes) as $key) {
                $oldValues[$key] = $model->getOriginal($key);
            }

            app(AuditLogger::class)->log(
                action: 'updated',
                auditable: $model,
                oldValues: $oldValues,
                newValues: $changes,
            );
        });

        static::deleted(function (Model $model): void {
            app(AuditLogger::class)->log(
                action: 'deleted',
                auditable: $model,
                oldValues: $model->getOriginal(),
                newValues: null,
            );
        });
    }

    /**
     * Resolve the farm ID associated with this auditable model, if any.
     */
    public function getAuditFarmId(): ?int
    {
        if (isset($this->farm_id)) {
            return (int) $this->farm_id;
        }

        return null;
    }
}
