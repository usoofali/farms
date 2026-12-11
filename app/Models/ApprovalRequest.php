<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\PermissionName;
use App\Notifications\SystemEventNotification;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $farm_id
 * @property string $action_type
 * @property string|null $approvable_type
 * @property int|null $approvable_id
 * @property array<string, mixed> $payload
 * @property string $reason
 * @property ApprovalStatus $status
 * @property int $requested_by
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'farm_id',
    'action_type',
    'approvable_type',
    'approvable_id',
    'payload',
    'reason',
    'status',
    'requested_by',
    'reviewed_by',
    'reviewed_at',
    'review_notes',
])]
class ApprovalRequest extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => ApprovalStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Notify approvers when a new approval request is created.
     */
    protected static function booted(): void
    {
        static::created(static function (ApprovalRequest $approval): void {
            if ($approval->status !== ApprovalStatus::Pending) {
                return;
            }

            $approval->loadMissing(['farm:id,name', 'requester:id,name']);
            $requesterName = $approval->requester->name ?? 'A staff member';
            $farmName = $approval->farm->name ?? null;

            app(FarmNotificationService::class)->notifyFarmUsers(
                farmId: $approval->farm_id,
                permission: PermissionName::ApprovalsReview->value,
                notification: new SystemEventNotification(
                    category: 'Approval Request',
                    title: "Approval needed: {$approval->action_type}",
                    message: "{$requesterName} asked for approval ({$approval->action_type}): {$approval->reason}",
                    actionUrl: '/admin/approvals',
                    actionLabel: 'Review Request',
                    farmName: $farmName,
                    severity: 'warning',
                ),
                excludeUserId: $approval->requested_by,
            );
        });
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
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
