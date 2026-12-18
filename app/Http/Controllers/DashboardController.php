<?php

namespace App\Http\Controllers;

use App\Enums\AlertStatus;
use App\Enums\ApprovalStatus;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Enums\MortalityType;
use App\Enums\PenStatus;
use App\Enums\PermissionName;
use App\Models\Alert;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\EggBooking;
use App\Models\Expense;
use App\Models\Farm;
use App\Models\FarmWeatherForecast;
use App\Models\MortalityRecord;
use App\Models\Pen;
use App\Models\User;
use App\Services\DailyPenSummaryService;
use App\Services\KpiCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the role-aware PFIMS management and operational dashboard.
     */
    public function __invoke(
        Request $request,
        KpiCalculationService $kpiService,
        DailyPenSummaryService $dailyPenSummaryService,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $activeFarmId = $request->hasSession() ? $request->session()->get('active_farm_id') : null;
        $scopedFarmId = $activeFarmId !== null ? (int) $activeFarmId : null;

        $rawPeriod = strtolower(trim((string) $request->string('period', 'daily')));
        $summaryPeriod = in_array($rawPeriod, ['daily', 'weekly', 'monthly'], true) ? $rawPeriod : 'daily';

        $rawDate = trim((string) $request->string('date'));
        $rawMonth = trim((string) $request->string('month'));

        if ($summaryPeriod === 'monthly' && preg_match('/^\d{4}-\d{2}$/', $rawMonth) === 1) {
            $parsedMonth = Carbon::createFromFormat('Y-m-d', $rawMonth.'-01');
            $summaryCarbon = ($parsedMonth instanceof Carbon && $parsedMonth->format('Y-m') === $rawMonth)
                ? Carbon::instance($parsedMonth)->startOfDay()
                : Carbon::today();
        } else {
            $parsedDate = $rawDate !== '' ? Carbon::createFromFormat('Y-m-d', $rawDate) : null;
            $summaryCarbon = ($parsedDate instanceof Carbon && $parsedDate->format('Y-m-d') === $rawDate)
                ? Carbon::instance($parsedDate)->startOfDay()
                : Carbon::today();
        }

        $summaryDate = $summaryCarbon->toDateString();
        $summaryMonth = $summaryCarbon->format('Y-m');
        $todayDate = Carbon::today()->toDateString();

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
                ->when($targetFarmIds !== [], static fn ($q) => $q->where(static function ($sub) use ($targetFarmIds, $user): void {
                    $sub->whereIn('farm_id', $targetFarmIds);
                    if ($user->hasAllFarmsAccess()) {
                        $sub->orWhereNull('farm_id');
                    }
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

        $canViewFinancials = $user->can(PermissionName::SalesView->value)
            || $user->can(PermissionName::ExpensesView->value);

        $kpi = $kpiService->farmSummary($targetFarmIds, 30);
        if (! $canViewFinancials) {
            $kpi['income_expenditure'] = [
                'sales_billed' => 0.0,
                'cash_collected' => 0.0,
                'customer_receivables' => 0.0,
                'purchases_total' => 0.0,
                'supplier_paid' => 0.0,
                'supplier_payables' => 0.0,
                'expenses_total' => 0.0,
                'net_cash_flow' => 0.0,
            ];
        }

        $eggTrend = $kpiService->dailyEggTrend($targetFarmIds, 7);
        $farmComparison = $kpiService->farmComparison($targetFarmIds, 30);
        if (! $canViewFinancials) {
            $farmComparison = array_map(static function (array $row): array {
                $row['cash_collected'] = 0.0;
                $row['expenses_total'] = 0.0;
                $row['net_cash_flow'] = 0.0;

                return $row;
            }, $farmComparison);
        }

        $canViewDailySummary = $user->canAny([
            PermissionName::DailyLogCreate->value,
            PermissionName::EggsView->value,
            PermissionName::MortalityView->value,
            PermissionName::ReportsView->value,
        ]);
        $dailyPenSummary = $canViewDailySummary
            ? $dailyPenSummaryService->forPeriod($targetFarmIds, $summaryPeriod, $summaryDate)
            : null;
        $todayPenTotals = null;
        if ($canViewDailySummary) {
            $todayPenTotals = ($summaryPeriod === 'daily' && $summaryDate === $todayDate && $dailyPenSummary !== null)
                ? $dailyPenSummary['totals']
                : $dailyPenSummaryService->forDate($targetFarmIds, $todayDate)['totals'];
        }

        $weekStartCarbon = $summaryCarbon->copy()->startOfWeek();
        $weekEndCarbon = $summaryCarbon->copy()->endOfWeek();
        $weekStart = $weekStartCarbon->toDateString();
        $weekEnd = $weekEndCarbon->toDateString();
        $thirtyDaysAgo = $summaryCarbon->copy()->subDays(29)->toDateString();

        /** @var list<array{id: int, name: string}> $farmList */
        $farmList = array_values(
            $farms->map(static fn (array $f): array => ['id' => (int) $f['id'], 'name' => (string) $f['name']])->all(),
        );

        $mortalitySummary = $user->can(PermissionName::MortalityView->value)
            ? $this->buildMortalitySummary(
                $targetFarmIds,
                $farmList,
                $summaryDate,
                $weekStart,
                $weekEnd,
                $thirtyDaysAgo,
                (float) $kpi['natural_mortality_pct'],
                $scopedFarmId,
            )
            : null;

        $expenseSummary = $user->can(PermissionName::ExpensesView->value)
            ? $this->buildExpenseSummary($targetFarmIds, $summaryCarbon, $summaryDate, $weekStart, $weekEnd)
            : null;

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
                ->where(static function ($q) use ($targetFarmIds, $user): void {
                    if ($user->hasAllFarmsAccess()) {
                        $q->where('fulfillment_scope', BookingScope::Pooled->value)
                            ->orWhereIn('farm_id', $targetFarmIds);
                    } else {
                        $q->whereIn('farm_id', $targetFarmIds);
                    }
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
            'summaryPeriod' => $summaryPeriod,
            'summaryDate' => $summaryDate,
            'summaryMonth' => $summaryMonth,
            'activeFarmId' => $scopedFarmId,
            'dailyPenSummary' => $dailyPenSummary,
            'todayPenTotals' => $todayPenTotals,
            'mortalitySummary' => $mortalitySummary,
            'expenseSummary' => $expenseSummary,
            'recentAuditLogs' => $recentAuditLogs,
            'kpi' => $kpi,
            'eggTrend' => $eggTrend,
            'farmComparison' => $farmComparison,
            'weatherForecasts' => $weatherForecasts,
            'openAlerts' => $openAlerts,
            'upcomingBookings' => $upcomingBookings,
        ]);
    }

    /**
     * @param  list<int>  $farmIds
     * @param  list<array{id: int, name: string}>  $farmList
     * @return array{
     *     scope_label: string,
     *     rate_30d_pct: float,
     *     selected_date: array{dead: int, culled: int, total: int},
     *     week: array{dead: int, culled: int, total: int},
     *     last_30_days: array{dead: int, culled: int, total: int},
     *     all_time: array{dead: int, culled: int, total: int},
     *     by_farm: list<array{farm_id: int, farm_name: string, selected_date_total: int, week_total: int, last_30_days_total: int, all_time_total: int}>
     * }
     */
    private function buildMortalitySummary(
        array $farmIds,
        array $farmList,
        string $summaryDate,
        string $weekStart,
        string $weekEnd,
        string $thirtyDaysAgo,
        float $rate30dPct,
        ?int $scopedFarmId,
    ): array {
        $selected = ['dead' => 0, 'culled' => 0, 'total' => 0];
        $week = ['dead' => 0, 'culled' => 0, 'total' => 0];
        $last30 = ['dead' => 0, 'culled' => 0, 'total' => 0];
        $allTime = ['dead' => 0, 'culled' => 0, 'total' => 0];

        /** @var array<int, array{farm_id: int, farm_name: string, selected_date_total: int, week_total: int, last_30_days_total: int, all_time_total: int}> $byFarmMap */
        $byFarmMap = [];
        foreach ($farmList as $f) {
            $byFarmMap[$f['id']] = [
                'farm_id' => $f['id'],
                'farm_name' => $f['name'],
                'selected_date_total' => 0,
                'week_total' => 0,
                'last_30_days_total' => 0,
                'all_time_total' => 0,
            ];
        }

        if ($farmIds !== []) {
            $records = MortalityRecord::query()
                ->whereIn('farm_id', $farmIds)
                ->get(['farm_id', 'record_date', 'type', 'quantity']);

            foreach ($records as $rec) {
                $qty = (int) $rec->quantity;
                $dateStr = $rec->record_date->toDateString();
                $isCulling = $rec->type === MortalityType::Culling;
                $bucketKey = $isCulling ? 'culled' : 'dead';
                $fId = (int) $rec->farm_id;

                $allTime[$bucketKey] += $qty;
                $allTime['total'] += $qty;
                if (isset($byFarmMap[$fId])) {
                    $byFarmMap[$fId]['all_time_total'] += $qty;
                }

                if ($dateStr === $summaryDate) {
                    $selected[$bucketKey] += $qty;
                    $selected['total'] += $qty;
                    if (isset($byFarmMap[$fId])) {
                        $byFarmMap[$fId]['selected_date_total'] += $qty;
                    }
                }

                if ($dateStr >= $weekStart && $dateStr <= $weekEnd) {
                    $week[$bucketKey] += $qty;
                    $week['total'] += $qty;
                    if (isset($byFarmMap[$fId])) {
                        $byFarmMap[$fId]['week_total'] += $qty;
                    }
                }

                if ($dateStr >= $thirtyDaysAgo && $dateStr <= $summaryDate) {
                    $last30[$bucketKey] += $qty;
                    $last30['total'] += $qty;
                    if (isset($byFarmMap[$fId])) {
                        $byFarmMap[$fId]['last_30_days_total'] += $qty;
                    }
                }
            }
        }

        $byFarm = count($farmList) > 1 ? array_values($byFarmMap) : [];
        $scopeLabel = ($scopedFarmId !== null && count($farmList) === 1)
            ? $farmList[0]['name']
            : 'All Selected Farms';

        return [
            'scope_label' => $scopeLabel,
            'rate_30d_pct' => $rate30dPct,
            'selected_date' => $selected,
            'week' => $week,
            'last_30_days' => $last30,
            'all_time' => $allTime,
            'by_farm' => $byFarm,
        ];
    }

    /**
     * @param  list<int>  $farmIds
     * @return array{
     *     selected_date_total: float,
     *     selected_date_count: int,
     *     this_week_total: float,
     *     this_week_count: int,
     *     daily_breakdown: list<array{date: string, day_label: string, count: int, total: float, is_selected: bool}>,
     *     weekly_breakdown: list<array{week_start: string, week_end: string, week_label: string, count: int, total: float, is_current_week: bool}>
     * }
     */
    private function buildExpenseSummary(
        array $farmIds,
        Carbon $summaryCarbon,
        string $summaryDate,
        string $weekStart,
        string $weekEnd,
    ): array {
        $windowStart = $summaryCarbon->copy()->startOfWeek()->subWeeks(5)->toDateString();

        $expenses = $farmIds === []
            ? collect()
            : Expense::query()
                ->whereIn('farm_id', $farmIds)
                ->whereDate('expense_date', '>=', $windowStart)
                ->whereDate('expense_date', '<=', $weekEnd)
                ->get(['expense_date', 'amount']);

        /** @var array<string, array{total: float, count: int}> $byDate */
        $byDate = [];
        foreach ($expenses as $exp) {
            $dStr = $exp->expense_date->toDateString();
            if (! isset($byDate[$dStr])) {
                $byDate[$dStr] = ['total' => 0.0, 'count' => 0];
            }
            $byDate[$dStr]['total'] += (float) $exp->amount;
            $byDate[$dStr]['count']++;
        }

        $selectedStats = $byDate[$summaryDate] ?? ['total' => 0.0, 'count' => 0];

        $dailyBreakdown = [];
        $thisWeekTotal = 0.0;
        $thisWeekCount = 0;

        $cursor = $summaryCarbon->copy()->startOfWeek();
        for ($i = 0; $i < 7; $i++) {
            $dStr = $cursor->toDateString();
            $dayStats = $byDate[$dStr] ?? ['total' => 0.0, 'count' => 0];
            $thisWeekTotal += $dayStats['total'];
            $thisWeekCount += $dayStats['count'];

            $dailyBreakdown[] = [
                'date' => $dStr,
                'day_label' => $cursor->format('D, d M'),
                'count' => $dayStats['count'],
                'total' => round($dayStats['total'], 2),
                'is_selected' => $dStr === $summaryDate,
            ];

            $cursor->addDay();
        }

        $weeklyBreakdown = [];
        for ($w = 0; $w < 6; $w++) {
            $ws = $summaryCarbon->copy()->startOfWeek()->subWeeks($w);
            $we = $ws->copy()->endOfWeek();
            $wsStr = $ws->toDateString();
            $weStr = $we->toDateString();

            $wTotal = 0.0;
            $wCount = 0;
            foreach ($byDate as $dStr => $stats) {
                if ($dStr >= $wsStr && $dStr <= $weStr) {
                    $wTotal += $stats['total'];
                    $wCount += $stats['count'];
                }
            }

            $weeklyBreakdown[] = [
                'week_start' => $wsStr,
                'week_end' => $weStr,
                'week_label' => $ws->format('d M').' – '.$we->format('d M Y'),
                'count' => $wCount,
                'total' => round($wTotal, 2),
                'is_current_week' => $w === 0,
            ];
        }

        return [
            'selected_date_total' => round($selectedStats['total'], 2),
            'selected_date_count' => $selectedStats['count'],
            'this_week_total' => round($thisWeekTotal, 2),
            'this_week_count' => $thisWeekCount,
            'daily_breakdown' => $dailyBreakdown,
            'weekly_breakdown' => $weeklyBreakdown,
        ];
    }
}
