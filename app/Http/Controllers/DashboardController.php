<?php

namespace App\Http\Controllers;

use App\Enums\AlertStatus;
use App\Enums\ApprovalStatus;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Enums\PenStatus;
use App\Enums\PermissionName;
use App\Models\Alert;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\EggBooking;
use App\Models\Farm;
use App\Models\FarmWeatherForecast;
use App\Models\Pen;
use App\Models\User;
use App\Services\KpiCalculationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the role-aware PFIMS management and operational dashboard.
     */
    public function __invoke(Request $request, KpiCalculationService $kpiService): Response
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

        $farms = Farm::query()
            ->whereIn('id', $targetFarmIds)
            ->withCount('pens')
            ->withSum('pens', 'capacity')
            ->withSum('pens', 'current_population')
            ->orderBy('name')
            ->get()
            ->map(static function (Farm $farm): array {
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
                ->when($targetFarmIds !== [], static fn ($q) => $q->where(static function ($sub) use ($targetFarmIds): void {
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

        $kpi = $kpiService->farmSummary($targetFarmIds, 30);
        $eggTrend = $kpiService->dailyEggTrend($targetFarmIds, 7);
        $farmComparison = $kpiService->farmComparison($targetFarmIds, 30);

        $weatherForecasts = FarmWeatherForecast::query()
            ->with('farm:id,code,name')
            ->whereIn('farm_id', $targetFarmIds)
            ->whereDate('forecast_date', '>=', now()->toDateString())
            ->orderBy('forecast_date')
            ->orderBy('farm_id')
            ->limit(8)
            ->get()
            ->map(static fn (FarmWeatherForecast $f): array => [
                'id' => $f->id,
                'farm_name' => $f->farm->name,
                'forecast_date' => $f->forecast_date->toDateString(),
                'temp_max_c' => (float) $f->temp_max_c,
                'temp_min_c' => (float) $f->temp_min_c,
                'humidity_max_pct' => (float) $f->humidity_max_pct,
                'stress_level' => $f->stress_level->value,
                'stress_level_label' => $f->stress_level->label(),
                'advisory_summary' => $f->advisory_summary,
            ]);

        $openAlerts = $user->can(PermissionName::AlertsView->value)
            ? Alert::query()
                ->with('farm:id,name')
                ->whereIn('status', [AlertStatus::Open->value, AlertStatus::Acknowledged->value])
                ->where(static function ($q) use ($targetFarmIds): void {
                    $q->whereNull('farm_id')->orWhereIn('farm_id', $targetFarmIds);
                })
                ->latest('triggered_at')
                ->limit(5)
                ->get()
                ->map(static fn (Alert $a): array => [
                    'id' => $a->id,
                    'farm_name' => $a->farm !== null ? $a->farm->name : 'All Farms',
                    'severity' => $a->severity->value,
                    'severity_label' => $a->severity->label(),
                    'title' => $a->title,
                    'triggered_at' => $a->triggered_at->diffForHumans(),
                ])
            : [];

        $upcomingBookings = $user->can(PermissionName::BookingsView->value)
            ? EggBooking::query()
                ->with(['customer:id,name', 'farm:id,name'])
                ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
                ->where(static function ($q) use ($targetFarmIds): void {
                    $q->where('fulfillment_scope', BookingScope::Pooled->value)
                        ->orWhereIn('farm_id', $targetFarmIds);
                })
                ->orderBy('queue_position')
                ->limit(5)
                ->get()
                ->map(static fn (EggBooking $b): array => [
                    'id' => $b->id,
                    'booking_reference' => $b->booking_reference,
                    'customer_name' => $b->customer->name,
                    'farm_name' => $b->farm !== null ? $b->farm->name : 'Pooled',
                    'crates_remaining' => $b->crates_remaining,
                    'promised_date' => $b->promised_date->toDateString(),
                    'is_at_risk' => $b->is_at_risk,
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
            'kpi' => $kpi,
            'eggTrend' => $eggTrend,
            'farmComparison' => $farmComparison,
            'weatherForecasts' => $weatherForecasts,
            'openAlerts' => $openAlerts,
            'upcomingBookings' => $upcomingBookings,
        ]);
    }
}
