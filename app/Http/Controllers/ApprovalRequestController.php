<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Http\Requests\ApprovalReviewRequest;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Notifications\SystemEventNotification;
use App\Services\AuditLogger;
use App\Services\Notifications\FarmNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalRequestController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();
        $status = $request->string('status')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $approvals = ApprovalRequest::query()
            ->with(['farm:id,code,name', 'requester:id,name', 'reviewer:id,name'])
            ->whereIn('farm_id', $accessibleFarmIds)
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('created_at')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (ApprovalRequest $approval): array => [
                'id' => $approval->id,
                'farm_id' => $approval->farm_id,
                'farm_name' => $approval->farm?->name,
                'action_type' => $approval->action_type,
                'reason' => $approval->reason,
                'payload' => $approval->payload,
                'status' => $approval->status->value,
                'requested_by' => $approval->requested_by,
                'requester_name' => $approval->requester?->name,
                'reviewer_name' => $approval->reviewer?->name,
                'reviewed_at' => $approval->reviewed_at?->toDateTimeString(),
                'review_notes' => $approval->review_notes,
                'created_at' => $approval->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('admin/approvals/Index', [
            'approvals' => $approvals,
            'filters' => [
                'status' => $status,
                'per_page' => $perPage,
            ],
            'statuses' => array_map(
                static fn (ApprovalStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                ApprovalStatus::cases(),
            ),
        ]);
    }

    public function approve(
        ApprovalReviewRequest $request,
        ApprovalRequest $approvalRequest,
        AuditLogger $auditLogger,
        FarmNotificationService $notifier,
    ): RedirectResponse {
        return $this->reviewRequest($request, $approvalRequest, ApprovalStatus::Approved, $auditLogger, $notifier);
    }

    public function reject(
        ApprovalReviewRequest $request,
        ApprovalRequest $approvalRequest,
        AuditLogger $auditLogger,
        FarmNotificationService $notifier,
    ): RedirectResponse {
        return $this->reviewRequest($request, $approvalRequest, ApprovalStatus::Rejected, $auditLogger, $notifier);
    }

    /**
     * Atomically review a pending approval request with separation-of-duties and row-level locking.
     */
    protected function reviewRequest(
        ApprovalReviewRequest $request,
        ApprovalRequest $approvalRequest,
        ApprovalStatus $decision,
        AuditLogger $auditLogger,
        FarmNotificationService $notifier,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessFarm($approvalRequest->farm_id), 403);

        $outcome = DB::transaction(function () use ($approvalRequest, $user, $decision, $request, $auditLogger): array {
            $locked = ApprovalRequest::query()
                ->whereKey($approvalRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->requested_by === $user->id) {
                return ['ok' => false, 'message' => 'You cannot review your own approval request.'];
            }

            if ($locked->status !== ApprovalStatus::Pending) {
                return ['ok' => false, 'message' => 'This approval request has already been reviewed.'];
            }

            $reviewNotes = $request->validated('review_notes');

            $locked->update([
                'status' => $decision,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_notes' => $reviewNotes,
            ]);

            $auditLogger->log(
                action: $decision->value,
                auditable: $locked,
                oldValues: ['status' => ApprovalStatus::Pending->value],
                newValues: ['status' => $decision->value],
                reason: $reviewNotes,
                farmId: $locked->farm_id,
            );

            return [
                'ok' => true,
                'message' => $decision === ApprovalStatus::Approved
                    ? 'Approval request approved.'
                    : 'Approval request rejected.',
            ];
        });

        if ($outcome['ok']) {
            $approvalRequest->loadMissing(['farm:id,name', 'requester']);
            $decisionWord = $decision === ApprovalStatus::Approved ? 'Approved' : 'Rejected';
            $notes = $request->validated('review_notes');
            $noteText = ! empty($notes) ? " Notes: {$notes}" : '';

            $notifier->notifyUser(
                $approvalRequest->requester,
                new SystemEventNotification(
                    category: 'Approval Decision',
                    title: "Your request was {$decisionWord}",
                    message: "{$user->name} {$decision->value} your request ({$approvalRequest->action_type}).{$noteText}",
                    actionUrl: '/admin/approvals',
                    actionLabel: 'View Approvals',
                    farmName: $approvalRequest->farm->name ?? null,
                    severity: $decision === ApprovalStatus::Approved ? 'info' : 'warning',
                ),
            );
        }

        return back()->with($outcome['ok'] ? 'success' : 'error', $outcome['message']);
    }
}
