<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Enums\PenStatus;
use App\Enums\PermissionName;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\Pen;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the PFIMS Phase 1 overview dashboard.
     */
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $activeFarmId = $request->hasSession() ? $request->session()->get('active_farm_id') : null;
        $scopedFarmId = $activeFarmId !== null ? (int) $activeFarmId : null;

        $accessibleFarmIds = $user->accessibleFarmIds();

        if ($scopedFarmId !== null && in_array($scopedFarmId, $accessibleFarmIds, true)) {
            $targetFarmIds = [$scopedFarmId];
        } else {
            $targetFarmIds = $accessibleFarmIds;
        }

        $farmsQuery = Farm::query()
            ->whereIn('id', $targetFarmIds)
            ->withCount('pens')
            ->withSum('pens', 'capacity')
            ->withSum('pens', 'current_population')
            ->orderBy('name');

        $farms = $farmsQuery->get()->map(static function (Farm $farm): array {
            $capacity = (int) ($farm->pens_sum_capacity ?? 0);
            $population = (int) ($farm->pens_sum_current_population ?? 0);

            return [
                'id' => $farm->id,
                'code' => $farm->code,
                'name' => $farm->name,
                'location' => $farm->location,
                'status' => $farm->status->value,
                'pens_count' => (int) ($farm->pens_count ?? 0),
                'capacity' => $capacity,
                'current_population' => $population,
                'utilization_pct' => $capacity > 0 ? round(($population / $capacity) * 100, 1) : 0.0,
            ];
        });

        $pensQuery = Pen::query()->whereIn('farm_id', $targetFarmIds);
        $totalCapacity = (int) (clone $pensQuery)->sum('capacity');
        $activeCapacity = (int) (clone $pensQuery)->where('status', PenStatus::Active->value)->sum('capacity');
        $totalPopulation = (int) (clone $pensQuery)->sum('current_population');
        $totalPens = (clone $pensQuery)->count();
        $activePens = (clone $pensQuery)->where('status', PenStatus::Active->value)->count();

        $pendingApprovals = $user->can(PermissionName::ApprovalsView->value)
            ? ApprovalRequest::query()
                ->whereIn('farm_id', $targetFarmIds)
                ->where('status', ApprovalStatus::Pending->value)
                ->count()
            : 0;

        $recentAuditLogs = $user->can(PermissionName::AuditLogsView->value)
            ? AuditLog::query()
                ->with(['user:id,name', 'farm:id,name'])
                ->when($targetFarmIds !== [], fn ($q) => $q->where(function ($sub) use ($targetFarmIds): void {
                    $sub->whereIn('farm_id', $targetFarmIds)->orWhereNull('farm_id');
                }))
                ->latest('created_at')
                ->limit(6)
                ->get()
                ->map(static fn (AuditLog $log): array => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'auditable_type' => $log->auditable_type !== null ? class_basename($log->auditable_type) : 'System',
                    'auditable_id' => $log->auditable_id,
                    'user_name' => $log->user->name ?? 'System',
                    'farm_name' => $log->farm?->name,
                    'created_at' => $log->created_at->toDateTimeString(),
                ])
            : [];

        return Inertia::render('Dashboard', [
            'stats' => [
                'farms_count' => $farms->count(),
                'total_pens' => $totalPens,
                'active_pens' => $activePens,
                'active_capacity' => $activeCapacity,
                'projected_capacity' => $totalCapacity,
                'current_population' => $totalPopulation,
                'pending_approvals' => $pendingApprovals,
            ],
            'farms' => $farms,
            'recentAuditLogs' => $recentAuditLogs,
        ]);
    }
}
