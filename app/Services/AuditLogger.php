<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * Record an immutable audit log entry.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(
        string $action,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?int $farmId = null,
        ?int $userId = null,
    ): AuditLog {
        $resolvedUserId = $userId ?? Auth::id();
        $resolvedFarmId = $farmId;

        if ($resolvedFarmId === null && $auditable !== null && method_exists($auditable, 'getAuditFarmId')) {
            /** @var int|null $resolvedFarmId */
            $resolvedFarmId = $auditable->getAuditFarmId();
        }

        $request = app()->bound('request') ? request() : null;

        return AuditLog::query()->create([
            'user_id' => $resolvedUserId !== null ? (int) $resolvedUserId : null,
            'farm_id' => $resolvedFarmId,
            'action' => $action,
            'auditable_type' => $auditable !== null ? $auditable::class : null,
            'auditable_id' => $auditable !== null ? (int) $auditable->getKey() : null,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $reason,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }
}
