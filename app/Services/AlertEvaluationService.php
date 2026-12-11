<?php

namespace App\Services;

use App\Enums\AlertSeverity;
use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Enums\BatchStage;
use App\Enums\BookingStatus;
use App\Enums\FarmStatus;
use App\Enums\InventoryCategory;
use App\Enums\InventoryTransactionType;
use App\Enums\MortalityType;
use App\Enums\PermissionName;
use App\Enums\VaccinationStatus;
use App\Enums\WeatherStressLevel;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\EggBooking;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\Farm;
use App\Models\FarmWeatherForecast;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\MortalityRecord;
use App\Models\PoultryBatch;
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Notifications\OperationalAlertNotification;
use Illuminate\Support\Facades\Notification;

class AlertEvaluationService
{
    /**
     * Evaluate all active alert rules across farms and create deduplicated alerts.
     *
     * @param  list<int>|null  $farmIds
     * @return array{created: int, notifications_sent: int}
     */
    public function evaluateAll(?array $farmIds = null): array
    {
        $rules = AlertRule::query()->where('is_active', true)->get()->keyBy(
            static fn (AlertRule $r): string => $r->alert_type->value,
        );

        $createdAlerts = [];

        if (isset($rules[AlertType::VaccinationDue->value])) {
            array_push($createdAlerts, ...$this->checkVaccinationDue($rules[AlertType::VaccinationDue->value], $farmIds));
        }

        if (isset($rules[AlertType::VaccinationOverdue->value])) {
            array_push($createdAlerts, ...$this->checkVaccinationOverdue($rules[AlertType::VaccinationOverdue->value], $farmIds));
        }

        if (isset($rules[AlertType::LowStock->value])) {
            array_push($createdAlerts, ...$this->checkLowStock($rules[AlertType::LowStock->value], $farmIds));
        }

        if (isset($rules[AlertType::AbnormalMortality->value])) {
            array_push($createdAlerts, ...$this->checkAbnormalMortality($rules[AlertType::AbnormalMortality->value], $farmIds));
        }

        if (isset($rules[AlertType::MedicalProductionDrop->value])) {
            array_push($createdAlerts, ...$this->checkMedicalProductionDrop($rules[AlertType::MedicalProductionDrop->value], $farmIds));
        }

        if (isset($rules[AlertType::SpentLayerRemoval->value])) {
            array_push($createdAlerts, ...$this->checkSpentLayerRemoval($rules[AlertType::SpentLayerRemoval->value], $farmIds));
        }

        if (isset($rules[AlertType::FeedDepletion->value])) {
            array_push($createdAlerts, ...$this->checkFeedDepletion($rules[AlertType::FeedDepletion->value], $farmIds));
        }

        if (isset($rules[AlertType::BookingSlippage->value])) {
            array_push($createdAlerts, ...$this->checkBookingSlippage($rules[AlertType::BookingSlippage->value], $farmIds));
        }

        if (isset($rules[AlertType::WeatherAdvisory->value])) {
            array_push($createdAlerts, ...$this->checkWeatherAdvisories($rules[AlertType::WeatherAdvisory->value], $farmIds));
        }

        $notificationsSent = 0;
        foreach ($createdAlerts as $alert) {
            $notificationsSent += $this->notifyRecipients($alert);
        }

        return [
            'created' => count($createdAlerts),
            'notifications_sent' => $notificationsSent,
        ];
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkVaccinationDue(AlertRule $rule, ?array $farmIds): array
    {
        $daysAhead = max(1, (int) ($rule->criteria['days_ahead'] ?? 3));
        $today = now()->toDateString();
        $until = now()->addDays($daysAhead)->toDateString();

        $records = VaccinationRecord::query()
            ->with(['farm:id,name', 'batch:id,batch_code'])
            ->where('status', VaccinationStatus::Scheduled->value)
            ->whereDate('scheduled_date', '>=', $today)
            ->whereDate('scheduled_date', '<=', $until)
            ->when($farmIds !== null, static fn ($q) => $q->whereIn('farm_id', $farmIds))
            ->get();

        $created = [];
        foreach ($records as $record) {
            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $record->farm_id,
                dedupeKey: "vac-due-{$record->id}",
                title: "Vaccine due soon: {$record->vaccine_name}",
                message: "Batch {$record->batch->batch_code} at {$record->farm->name} is scheduled for {$record->vaccine_name} on {$record->scheduled_date->toDateString()}.",
                relatedType: VaccinationRecord::class,
                relatedId: $record->id,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkVaccinationOverdue(AlertRule $rule, ?array $farmIds): array
    {
        $today = now()->toDateString();

        $records = VaccinationRecord::query()
            ->with(['farm:id,name', 'batch:id,batch_code'])
            ->whereIn('status', [VaccinationStatus::Scheduled->value, VaccinationStatus::Overdue->value])
            ->whereDate('scheduled_date', '<', $today)
            ->when($farmIds !== null, static fn ($q) => $q->whereIn('farm_id', $farmIds))
            ->get();

        $created = [];
        foreach ($records as $record) {
            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $record->farm_id,
                dedupeKey: "vac-overdue-{$record->id}",
                title: "Overdue vaccine: {$record->vaccine_name}",
                message: "Batch {$record->batch->batch_code} at {$record->farm->name} missed its scheduled {$record->vaccine_name} on {$record->scheduled_date->toDateString()}. Please attend right away.",
                relatedType: VaccinationRecord::class,
                relatedId: $record->id,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkLowStock(AlertRule $rule, ?array $farmIds): array
    {
        $items = InventoryItem::query()
            ->with('farm:id,name')
            ->where('is_active', true)
            ->whereColumn('current_stock', '<=', 'reorder_level')
            ->where('reorder_level', '>', 0)
            ->when($farmIds !== null, static fn ($q) => $q->whereIn('farm_id', $farmIds))
            ->get();

        $created = [];
        foreach ($items as $item) {
            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $item->farm_id,
                dedupeKey: "low-stock-{$item->id}",
                title: "Low stock: {$item->name}",
                message: "{$item->name} at {$item->farm->name} has {$item->current_stock} {$item->base_unit} left (reorder level is {$item->reorder_level} {$item->base_unit}).",
                relatedType: InventoryItem::class,
                relatedId: $item->id,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkAbnormalMortality(AlertRule $rule, ?array $farmIds): array
    {
        $maxPct = (float) ($rule->criteria['max_daily_mortality_pct'] ?? 1.0);
        $today = now()->toDateString();

        $rows = MortalityRecord::query()
            ->where('type', MortalityType::Mortality->value)
            ->whereDate('record_date', $today)
            ->when($farmIds !== null, static fn ($q) => $q->whereIn('farm_id', $farmIds))
            ->selectRaw('poultry_batch_id, farm_id, SUM(quantity) as dead_today')
            ->groupBy('poultry_batch_id', 'farm_id')
            ->get();

        $created = [];
        foreach ($rows as $row) {
            /** @var PoultryBatch|null $batch */
            $batch = PoultryBatch::query()->find((int) $row->getAttribute('poultry_batch_id'));
            if ($batch === null) {
                continue;
            }

            $deadToday = (int) $row->getAttribute('dead_today');
            $startingPop = max(1, $batch->current_population + $deadToday);
            $pct = round(($deadToday / $startingPop) * 100, 2);

            if ($pct < $maxPct) {
                continue;
            }

            $farmId = (int) $row->getAttribute('farm_id');
            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $farmId,
                dedupeKey: "mortality-{$batch->id}-{$today}",
                title: "High bird deaths in {$batch->batch_code}",
                message: "{$deadToday} bird deaths recorded today in {$batch->batch_code} ({$pct}% of flock, above the {$maxPct}% warning level). Inspect the pen now.",
                relatedType: PoultryBatch::class,
                relatedId: $batch->id,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkMedicalProductionDrop(AlertRule $rule, ?array $farmIds): array
    {
        $minAgeWeeks = (int) ($rule->criteria['min_age_weeks'] ?? 22);
        $maxAgeWeeks = (int) ($rule->criteria['max_age_weeks'] ?? 104);
        $minProdPct = (float) ($rule->criteria['min_production_pct'] ?? 60.0);
        $days = max(1, (int) ($rule->criteria['sustained_days'] ?? 3));

        $since = now()->subDays($days - 1)->toDateString();
        $today = now()->toDateString();

        $saleableGradeIds = array_values(EggGrade::query()->where('is_saleable', true)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
        if ($saleableGradeIds === []) {
            return [];
        }

        $batches = PoultryBatch::query()
            ->with('activeAllocations')
            ->whereIn('stage', [BatchStage::Laying->value, BatchStage::Declining->value])
            ->where('current_population', '>', 0)
            ->get();

        $created = [];
        foreach ($batches as $batch) {
            $ageWeeks = $batch->ageInWeeks();
            if ($ageWeeks < $minAgeWeeks || $ageWeeks >= $maxAgeWeeks) {
                continue;
            }

            $farmId = $batch->activeAllocations->first()->farm_id ?? $batch->origin_farm_id;
            if ($farmIds !== null && ! in_array($farmId, $farmIds, true)) {
                continue;
            }

            $eggs = (int) EggProduction::query()
                ->where('poultry_batch_id', $batch->id)
                ->whereIn('egg_grade_id', $saleableGradeIds)
                ->whereDate('production_date', '>=', $since)
                ->sum('quantity_eggs');

            $daysLogged = EggProduction::query()
                ->where('poultry_batch_id', $batch->id)
                ->whereDate('production_date', '>=', $since)
                ->distinct('production_date')
                ->count('production_date');

            if ($daysLogged === 0) {
                continue;
            }

            $henDayPct = round(($eggs / max(1, $batch->current_population * $daysLogged)) * 100, 1);
            if ($henDayPct >= $minProdPct) {
                continue;
            }

            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $farmId,
                dedupeKey: "medical-drop-{$batch->id}-{$today}",
                title: "Egg laying drop in young flock {$batch->batch_code}",
                message: "{$batch->batch_code} (age {$ageWeeks} weeks) averaged {$henDayPct}% laying over the last {$daysLogged} logged day(s), below {$minProdPct}%. Arrange a vet / medical check.",
                relatedType: PoultryBatch::class,
                relatedId: $batch->id,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkSpentLayerRemoval(AlertRule $rule, ?array $farmIds): array
    {
        $minAgeWeeks = (int) ($rule->criteria['min_age_weeks'] ?? 78);
        $maxProdPct = (float) ($rule->criteria['max_production_pct'] ?? 55.0);
        $minCoveragePct = (float) ($rule->criteria['min_feed_cost_coverage_pct'] ?? 110.0);
        $days = max(1, (int) ($rule->criteria['sustained_days'] ?? 7));

        $since = now()->subDays($days - 1)->toDateString();
        $today = now()->toDateString();

        $grades = EggGrade::query()->where('is_saleable', true)->get()->keyBy('id');
        if ($grades->isEmpty()) {
            return [];
        }

        $batches = PoultryBatch::query()
            ->with('activeAllocations')
            ->whereIn('stage', [BatchStage::Laying->value, BatchStage::Declining->value])
            ->where('current_population', '>', 0)
            ->get();

        $created = [];
        foreach ($batches as $batch) {
            $ageWeeks = $batch->ageInWeeks();
            if ($ageWeeks < $minAgeWeeks) {
                continue;
            }

            $farmId = $batch->activeAllocations->first()->farm_id ?? $batch->origin_farm_id;
            if ($farmIds !== null && ! in_array($farmId, $farmIds, true)) {
                continue;
            }

            $productions = EggProduction::query()
                ->where('poultry_batch_id', $batch->id)
                ->whereIn('egg_grade_id', $grades->keys()->all())
                ->whereDate('production_date', '>=', $since)
                ->get();

            if ($productions->isEmpty()) {
                continue;
            }

            $totalEggs = 0;
            $eggValue = 0.0;
            $dates = [];
            foreach ($productions as $prod) {
                $totalEggs += $prod->quantity_eggs;
                $dates[$prod->production_date->toDateString()] = true;
                $grade = $grades->get($prod->egg_grade_id);
                if ($grade !== null) {
                    $eggValue += ($prod->quantity_eggs / max(1, $grade->eggs_per_crate)) * (float) $grade->default_crate_price;
                }
            }

            $daysLogged = max(1, count($dates));
            $henDayPct = round(($totalEggs / max(1, $batch->current_population * $daysLogged)) * 100, 1);

            $feedTransactions = InventoryTransaction::query()
                ->where('poultry_batch_id', $batch->id)
                ->whereIn('type', [InventoryTransactionType::Issue->value, InventoryTransactionType::Consumption->value])
                ->whereDate('transaction_date', '>=', $since)
                ->get();

            $feedCost = 0.0;
            foreach ($feedTransactions as $tx) {
                $feedCost += abs((float) $tx->quantity_base) * (float) $tx->unit_cost;
            }

            $coveragePct = $feedCost > 0 ? round(($eggValue / $feedCost) * 100, 1) : null;
            $lowProduction = $henDayPct < $maxProdPct;
            $lowFeedCoverage = $coveragePct !== null && $coveragePct < $minCoveragePct;

            if (! $lowProduction && ! $lowFeedCoverage) {
                continue;
            }

            $coverageText = $coveragePct !== null ? " Egg value covers {$coveragePct}% of feed cost." : '';
            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $farmId,
                dedupeKey: "spent-layer-{$batch->id}-{$today}",
                title: "Review old layers in {$batch->batch_code}",
                message: "{$batch->batch_code} is {$ageWeeks} weeks old with {$henDayPct}% laying rate over {$daysLogged} day(s).{$coverageText} Consider selling as spent layers.",
                relatedType: PoultryBatch::class,
                relatedId: $batch->id,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkFeedDepletion(AlertRule $rule, ?array $farmIds): array
    {
        $minDays = max(1, (int) ($rule->criteria['min_days_remaining'] ?? 5));
        $since = now()->subDays(6)->toDateString();
        $today = now()->toDateString();

        $farms = Farm::query()
            ->where('status', FarmStatus::Active->value)
            ->when($farmIds !== null, static fn ($q) => $q->whereIn('id', $farmIds))
            ->get();

        $created = [];
        foreach ($farms as $farm) {
            $feedItemIds = InventoryItem::query()
                ->where('farm_id', $farm->id)
                ->where('category', InventoryCategory::Feed->value)
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            if ($feedItemIds === []) {
                continue;
            }

            $totalStockKg = (float) InventoryItem::query()
                ->whereIn('id', $feedItemIds)
                ->sum('current_stock');

            $used7DaysKg = (float) InventoryTransaction::query()
                ->whereIn('inventory_item_id', $feedItemIds)
                ->whereIn('type', [InventoryTransactionType::Issue->value, InventoryTransactionType::Consumption->value])
                ->whereDate('transaction_date', '>=', $since)
                ->selectRaw('COALESCE(SUM(ABS(quantity_base)), 0) as total_used')
                ->value('total_used');

            if ($used7DaysKg <= 0) {
                continue;
            }

            $avgDailyKg = $used7DaysKg / 7;
            $daysLeft = round($totalStockKg / $avgDailyKg, 1);

            if ($daysLeft > $minDays) {
                continue;
            }

            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $farm->id,
                dedupeKey: "feed-depletion-{$farm->id}-{$today}",
                title: "Feed running out at {$farm->name}",
                message: "Total feed at {$farm->name} is {$totalStockKg} kg, enough for about {$daysLeft} day(s) at current usage (~".round($avgDailyKg, 1).' kg/day).',
                relatedType: Farm::class,
                relatedId: $farm->id,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkBookingSlippage(AlertRule $rule, ?array $farmIds): array
    {
        $bookings = EggBooking::query()
            ->with(['customer:id,name', 'farm:id,name'])
            ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
            ->where('is_at_risk', true)
            ->when($farmIds !== null, static fn ($q) => $q->where(static function ($sub) use ($farmIds): void {
                $sub->whereIn('farm_id', $farmIds)->orWhereNull('farm_id');
            }))
            ->get();

        $created = [];
        foreach ($bookings as $booking) {
            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $booking->farm_id,
                dedupeKey: "booking-slippage-{$booking->id}",
                title: "Booking behind schedule: {$booking->booking_reference}",
                message: "{$booking->customer->name} was promised {$booking->promised_date->toDateString()}, but current stock/laying speed now estimates {$booking->safe_promised_date->toDateString()}.",
                relatedType: EggBooking::class,
                relatedId: $booking->id,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    /**
     * @param  list<int>|null  $farmIds
     * @return list<Alert>
     */
    private function checkWeatherAdvisories(AlertRule $rule, ?array $farmIds): array
    {
        $daysAhead = max(1, (int) ($rule->criteria['days_ahead'] ?? 4));
        $today = now()->toDateString();
        $until = now()->addDays($daysAhead - 1)->toDateString();

        $forecasts = FarmWeatherForecast::query()
            ->with('farm:id,name')
            ->whereDate('forecast_date', '>=', $today)
            ->whereDate('forecast_date', '<=', $until)
            ->where('stress_level', '!=', WeatherStressLevel::Normal->value)
            ->when($farmIds !== null, static fn ($q) => $q->whereIn('farm_id', $farmIds))
            ->get();

        $created = [];
        foreach ($forecasts as $forecast) {
            $severity = $forecast->stress_level === WeatherStressLevel::SevereHeat
                ? AlertSeverity::Critical
                : $rule->severity;

            $dateStr = $forecast->forecast_date->toDateString();
            $alert = $this->createIfNotDuplicate(
                rule: $rule,
                farmId: $forecast->farm_id,
                dedupeKey: "weather-{$forecast->farm_id}-{$dateStr}",
                title: "{$forecast->stress_level->label()} forecast for {$forecast->farm->name} ({$dateStr})",
                message: $forecast->advisory_summary,
                relatedType: FarmWeatherForecast::class,
                relatedId: $forecast->id,
                severityOverride: $severity,
            );
            if ($alert !== null) {
                $created[] = $alert;
            }
        }

        return $created;
    }

    private function createIfNotDuplicate(
        AlertRule $rule,
        ?int $farmId,
        string $dedupeKey,
        string $title,
        string $message,
        ?string $relatedType = null,
        ?int $relatedId = null,
        ?AlertSeverity $severityOverride = null,
    ): ?Alert {
        $alreadyActive = Alert::query()
            ->where('dedupe_key', $dedupeKey)
            ->whereIn('status', [AlertStatus::Open->value, AlertStatus::Acknowledged->value])
            ->exists();

        if ($alreadyActive) {
            return null;
        }

        /** @var Alert $alert */
        $alert = Alert::query()->create([
            'alert_rule_id' => $rule->id,
            'farm_id' => $farmId,
            'alert_type' => $rule->alert_type,
            'severity' => $severityOverride ?? $rule->severity,
            'status' => AlertStatus::Open,
            'title' => $title,
            'message' => $message,
            'dedupe_key' => $dedupeKey,
            'related_type' => $relatedType,
            'related_id' => $relatedId,
            'triggered_at' => now(),
        ]);

        return $alert->loadMissing('farm');
    }

    private function notifyRecipients(Alert $alert): int
    {
        $includeEmail = (bool) ($alert->rule->notify_email ?? true);

        $recipients = User::query()
            ->where('is_active', true)
            ->get()
            ->filter(static function (User $user) use ($alert): bool {
                if (! $user->can(PermissionName::AlertsView->value)) {
                    return false;
                }

                return $alert->farm_id === null || $user->canAccessFarm($alert->farm_id);
            });

        if ($recipients->isEmpty()) {
            return 0;
        }

        Notification::send($recipients, new OperationalAlertNotification($alert, $includeEmail));

        return $recipients->count();
    }
}
