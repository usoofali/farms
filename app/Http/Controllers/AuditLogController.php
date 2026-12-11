<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $search = $request->string('search')->trim()->toString();
        $action = $request->string('action')->trim()->toString();
        $farmId = $request->filled('farm_id') ? $request->integer('farm_id') : null;
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $logs = AuditLog::query()
            ->with(['user:id,name,email', 'farm:id,code,name'])
            ->when(! $user->hasAllFarmsAccess(), function ($query) use ($accessibleFarmIds): void {
                $query->whereIn('farm_id', $accessibleFarmIds);
            })
            ->when($farmId !== null && in_array($farmId, $accessibleFarmIds, true), fn ($q) => $q->where('farm_id', $farmId))
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('auditable_type', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('created_at')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (AuditLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'auditable_type' => $log->auditable_type !== null ? class_basename($log->auditable_type) : 'System',
                'auditable_id' => $log->auditable_id,
                'user_name' => $log->user->name ?? 'System',
                'farm_name' => $log->farm?->name,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'reason' => $log->reason,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at->toDateTimeString(),
            ]);

        return Inertia::render('admin/audit-logs/Index', [
            'logs' => $logs,
            'farms' => Farm::query()->accessibleTo($user)->orderBy('name')->get(['id', 'code', 'name']),
            'actions' => ['created', 'updated', 'deleted', 'approved', 'rejected', 'activated', 'deactivated', 'login'],
            'filters' => [
                'search' => $search,
                'action' => $action,
                'farm_id' => $farmId,
                'per_page' => $perPage,
            ],
        ]);
    }
}
