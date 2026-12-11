<?php

namespace App\Http\Controllers;

use App\Enums\AlertSeverity;
use App\Enums\AlertStatus;
use App\Http\Requests\AlertRuleUpdateRequest;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Farm;
use App\Models\FarmWeatherForecast;
use App\Models\User;
use App\Services\AlertEvaluationService;
use App\Services\Weather\WeatherAdvisoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AlertController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $farmId = $request->filled('farm_id') ? $request->integer('farm_id') : null;
        $statusFilter = $request->filled('status') ? (string) $request->string('status') : AlertStatus::Open->value;
        if ($statusFilter === 'all') {
            $statusFilter = null;
        }
        $perPage = min(max($request->integer('per_page', 15), 5), 50);

        $scopedFarmIds = $farmId !== null && in_array($farmId, $accessibleFarmIds, true)
            ? [$farmId]
            : $accessibleFarmIds;

        $alerts = Alert::query()
            ->with(['farm:id,code,name', 'acknowledger:id,name', 'resolver:id,name'])
            ->where(static function ($q) use ($scopedFarmIds): void {
                $q->whereNull('farm_id')->orWhereIn('farm_id', $scopedFarmIds);
            })
            ->when($statusFilter !== null, static fn ($q) => $q->where('status', $statusFilter))
            ->latest('triggered_at')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Alert $alert): array => [
                'id' => $alert->id,
                'farm_name' => $alert->farm !== null ? $alert->farm->name : 'All Farms',
                'alert_type' => $alert->alert_type->value,
                'alert_type_label' => $alert->alert_type->label(),
                'severity' => $alert->severity->value,
                'severity_label' => $alert->severity->label(),
                'status' => $alert->status->value,
                'status_label' => $alert->status->label(),
                'title' => $alert->title,
                'message' => $alert->message,
                'triggered_at' => $alert->triggered_at->format('Y-m-d H:i'),
                'acknowledged_by' => $alert->acknowledger?->name,
                'resolved_by' => $alert->resolver?->name,
                'resolution_notes' => $alert->resolution_notes,
            ]);

        $forecasts = FarmWeatherForecast::query()
            ->with('farm:id,code,name,location')
            ->whereIn('farm_id', $scopedFarmIds)
            ->whereDate('forecast_date', '>=', now()->toDateString())
            ->orderBy('forecast_date')
            ->orderBy('farm_id')
            ->get()
            ->map(static fn (FarmWeatherForecast $f): array => [
                'id' => $f->id,
                'farm_name' => $f->farm->name,
                'forecast_date' => $f->forecast_date->toDateString(),
                'temp_max_c' => (float) $f->temp_max_c,
                'temp_min_c' => (float) $f->temp_min_c,
                'humidity_max_pct' => (float) $f->humidity_max_pct,
                'precipitation_mm' => (float) $f->precipitation_mm,
                'wind_speed_max_kmh' => (float) $f->wind_speed_max_kmh,
                'thi_max' => (float) $f->thi_max,
                'stress_level' => $f->stress_level->value,
                'stress_level_label' => $f->stress_level->label(),
                'advisory_summary' => $f->advisory_summary,
                'fetched_at' => $f->fetched_at->format('Y-m-d H:i'),
            ]);

        $rules = AlertRule::query()
            ->orderBy('id')
            ->get()
            ->map(static fn (AlertRule $r): array => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'alert_type_label' => $r->alert_type->label(),
                'severity' => $r->severity->value,
                'severity_label' => $r->severity->label(),
                'criteria' => $r->criteria,
                'notify_email' => $r->notify_email,
                'is_active' => $r->is_active,
                'description' => $r->description,
            ]);

        $openBase = Alert::query()->where(static function ($q) use ($accessibleFarmIds): void {
            $q->whereNull('farm_id')->orWhereIn('farm_id', $accessibleFarmIds);
        });

        return Inertia::render('alerts/Index', [
            'alerts' => $alerts,
            'forecasts' => $forecasts,
            'rules' => $rules,
            'filters' => [
                'farm_id' => $farmId,
                'status' => $statusFilter ?? 'all',
                'per_page' => $perPage,
            ],
            'summary' => [
                'open_count' => (clone $openBase)->where('status', AlertStatus::Open->value)->count(),
                'critical_open_count' => (clone $openBase)
                    ->whereIn('status', [AlertStatus::Open->value, AlertStatus::Acknowledged->value])
                    ->where('severity', AlertSeverity::Critical->value)
                    ->count(),
                'acknowledged_count' => (clone $openBase)->where('status', AlertStatus::Acknowledged->value)->count(),
            ],
            'farms' => Farm::query()
                ->whereIn('id', $accessibleFarmIds)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'severities' => array_map(
                static fn (AlertSeverity $s): array => [
                    'value' => $s->value,
                    'label' => $s->label(),
                ],
                AlertSeverity::cases(),
            ),
            'statuses' => array_map(
                static fn (AlertStatus $s): array => [
                    'value' => $s->value,
                    'label' => $s->label(),
                ],
                AlertStatus::cases(),
            ),
        ]);
    }

    public function evaluateNow(Request $request, AlertEvaluationService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $service->evaluateAll($user->accessibleFarmIds());

        return redirect()->back()->with('success', "Alert check finished: {$result['created']} new alert(s) found.");
    }

    public function refreshWeather(
        Request $request,
        WeatherAdvisoryService $weatherService,
        AlertEvaluationService $alertService,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $farmIds = $user->accessibleFarmIds();
        $result = $weatherService->refreshForFarms($farmIds);
        $alertService->evaluateAll($farmIds);

        return redirect()->back()->with('success', "Outside weather forecast refreshed for {$result['updated_farms']} farm(s).");
    }

    public function acknowledge(Request $request, Alert $alert): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($alert->farm_id !== null && ! in_array($alert->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this alert.');
        }

        if ($alert->status === AlertStatus::Open) {
            $alert->update([
                'status' => AlertStatus::Acknowledged,
                'acknowledged_by' => $user->id,
                'acknowledged_at' => now(),
            ]);
        }

        return redirect()->back()->with('success', 'Alert marked as seen.');
    }

    public function resolve(Request $request, Alert $alert): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($alert->farm_id !== null && ! in_array($alert->farm_id, $user->accessibleFarmIds(), true)) {
            abort(403, 'You do not have access to this alert.');
        }

        $validated = $request->validate([
            'resolution_notes' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $alert->update([
            'status' => AlertStatus::Resolved,
            'acknowledged_by' => $alert->acknowledged_by ?? $user->id,
            'acknowledged_at' => $alert->acknowledged_at ?? now(),
            'resolved_by' => $user->id,
            'resolved_at' => now(),
            'resolution_notes' => $validated['resolution_notes'],
        ]);

        return redirect()->back()->with('success', 'Alert marked as done.');
    }

    public function updateRule(AlertRuleUpdateRequest $request, AlertRule $alertRule): RedirectResponse
    {
        $validated = $request->validated();

        $alertRule->update([
            'name' => $validated['name'],
            'severity' => $validated['severity'],
            'notify_email' => (bool) $validated['notify_email'],
            'is_active' => (bool) $validated['is_active'],
            'criteria' => $validated['criteria'],
        ]);

        return redirect()->back()->with('success', "Rule \"{$alertRule->name}\" updated.");
    }
}
