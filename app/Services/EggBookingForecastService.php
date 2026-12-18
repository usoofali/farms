<?php

namespace App\Services;

use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Models\EggBooking;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\SystemSetting;
use Illuminate\Support\Carbon;

class EggBookingForecastService
{
    /**
     * Estimate ready dates for a new booking request ahead of existing queued commitments.
     *
     * @return array{
     *     current_saleable_crates: float,
     *     existing_committed_crates: int,
     *     net_available_now_crates: float,
     *     rolling_daily_crates: float,
     *     safe_daily_crates: float,
     *     days_to_ready: int,
     *     projected_ready_date: string,
     *     safe_promised_date: string
     * }
     */
    public function simulateOrder(
        ?int $farmId,
        BookingScope $scope,
        ?int $eggGradeId,
        int $cratesOrdered,
        ?int $excludeBookingId = null,
    ): array {
        $farmIds = $this->resolveScopeFarmIds($farmId, $scope);
        $saleableGradeIds = $this->resolveSaleableGradeIds($eggGradeId);

        $currentStockCrates = $this->currentSaleableStockCrates($farmIds, $saleableGradeIds);
        $rollingDailyCrates = $this->rollingDailySaleableCrates($farmIds, $saleableGradeIds);

        $safetyFactor = (float) SystemSetting::getValue('booking_safety_factor', config('farms.booking_safety_factor', 0.90));
        $bufferDays = (int) SystemSetting::getValue('booking_buffer_days', config('farms.booking_buffer_days', 1));
        $safeDailyCrates = max(0.0, round($rollingDailyCrates * max(0.1, min(1.0, $safetyFactor)), 2));

        $existingCommitted = (int) EggBooking::query()
            ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
            ->when($excludeBookingId !== null, fn ($q) => $q->where('id', '!=', $excludeBookingId))
            ->when($scope === BookingScope::SingleFarm && $farmId !== null, function ($q) use ($farmId): void {
                $q->where(function ($sub) use ($farmId): void {
                    $sub->where('farm_id', $farmId)
                        ->orWhere('fulfillment_scope', BookingScope::Pooled->value);
                });
            })
            ->when($eggGradeId !== null, function ($q) use ($eggGradeId): void {
                $q->where(function ($sub) use ($eggGradeId): void {
                    $sub->where('egg_grade_id', $eggGradeId)
                        ->orWhereNull('egg_grade_id');
                });
            })
            ->sum('crates_remaining');

        $netAvailableNow = max(0.0, round($currentStockCrates - $existingCommitted, 2));
        $cumulativeNeeded = max(0.0, ($existingCommitted + $cratesOrdered) - $currentStockCrates);

        $rawDays = $cumulativeNeeded <= 0
            ? 0
            : ($rollingDailyCrates > 0 ? (int) ceil($cumulativeNeeded / $rollingDailyCrates) : 30);

        $safeDays = $cumulativeNeeded <= 0
            ? 0
            : ($safeDailyCrates > 0 ? (int) ceil($cumulativeNeeded / $safeDailyCrates) : 30);

        $projectedDate = now()->addDays($rawDays)->toDateString();
        $safePromisedDate = now()->addDays($safeDays + max(0, $bufferDays))->toDateString();

        return [
            'current_saleable_crates' => round($currentStockCrates, 1),
            'existing_committed_crates' => $existingCommitted,
            'net_available_now_crates' => $netAvailableNow,
            'rolling_daily_crates' => round($rollingDailyCrates, 1),
            'safe_daily_crates' => round($safeDailyCrates, 1),
            'days_to_ready' => $safeDays + max(0, $bufferDays),
            'projected_ready_date' => $projectedDate,
            'safe_promised_date' => $safePromisedDate,
        ];
    }

    /**
     * Recalculate projected_ready_date, safe_promised_date, and slippage flag across all open bookings.
     */
    public function recalculateQueue(): void
    {
        $safetyFactor = (float) SystemSetting::getValue('booking_safety_factor', config('farms.booking_safety_factor', 0.90));
        $bufferDays = (int) SystemSetting::getValue('booking_buffer_days', config('farms.booking_buffer_days', 1));

        $openBookings = EggBooking::query()
            ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
            ->orderBy('queue_position')
            ->orderBy('id')
            ->get();

        $committedAheadByKey = [];

        foreach ($openBookings as $booking) {
            $farmIds = $this->resolveScopeFarmIds($booking->farm_id, $booking->fulfillment_scope);
            $saleableGradeIds = $this->resolveSaleableGradeIds($booking->egg_grade_id);
            $scopeKey = implode(',', $farmIds).'|'.implode(',', $saleableGradeIds);

            $stockCrates = $this->currentSaleableStockCrates($farmIds, $saleableGradeIds);
            $rollingDaily = $this->rollingDailySaleableCrates($farmIds, $saleableGradeIds);
            $safeDaily = max(0.0, $rollingDaily * max(0.1, min(1.0, $safetyFactor)));

            $priorCommitted = (int) ($committedAheadByKey[$scopeKey] ?? 0);
            $cumulativeNeeded = max(0.0, ($priorCommitted + $booking->crates_remaining) - $stockCrates);

            $rawDays = $cumulativeNeeded <= 0
                ? 0
                : ($rollingDaily > 0 ? (int) ceil($cumulativeNeeded / $rollingDaily) : 30);

            $safeDays = $cumulativeNeeded <= 0
                ? 0
                : ($safeDaily > 0 ? (int) ceil($cumulativeNeeded / $safeDaily) : 30);

            $projectedDate = Carbon::today()->addDays($rawDays);
            $safePromisedDate = Carbon::today()->addDays($safeDays + max(0, $bufferDays));

            $booking->update([
                'projected_ready_date' => $projectedDate->toDateString(),
                'safe_promised_date' => $safePromisedDate->toDateString(),
                'is_at_risk' => $projectedDate->gt($booking->promised_date),
            ]);

            $committedAheadByKey[$scopeKey] = $priorCommitted + $booking->crates_remaining;
        }
    }

    /**
     * Total unfulfilled crates committed across open bookings for a specific farm & grade.
     */
    public function reservedCratesForFarmGrade(int $farmId, int $eggGradeId): int
    {
        $specific = (int) EggBooking::query()
            ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
            ->where('fulfillment_scope', BookingScope::SingleFarm->value)
            ->where('farm_id', $farmId)
            ->where('egg_grade_id', $eggGradeId)
            ->sum('crates_remaining');

        return $specific;
    }

    /**
     * Total unfulfilled crates committed on a farm (including grade-specific and mixed bookings).
     */
    public function totalReservedCratesOnFarm(int $farmId): int
    {
        return (int) EggBooking::query()
            ->whereIn('status', [BookingStatus::Queued->value, BookingStatus::PartiallyFulfilled->value])
            ->where('fulfillment_scope', BookingScope::SingleFarm->value)
            ->where('farm_id', $farmId)
            ->sum('crates_remaining');
    }

    /**
     * @param  list<int>  $farmIds
     * @param  list<int>  $gradeIds
     */
    public function currentSaleableStockCrates(array $farmIds, array $gradeIds): float
    {
        if ($farmIds === [] || $gradeIds === []) {
            return 0.0;
        }

        $grades = EggGrade::query()->whereIn('id', $gradeIds)->get(['id', 'eggs_per_crate'])->keyBy('id');
        $totalCrates = 0.0;

        foreach ($farmIds as $fId) {
            foreach ($gradeIds as $gId) {
                $balanceEggs = (int) (EggStockMovement::query()
                    ->where('farm_id', $fId)
                    ->where('egg_grade_id', $gId)
                    ->latest('id')
                    ->value('balance_after_eggs') ?? 0);

                $perCrate = max(1, (int) ($grades[$gId]->eggs_per_crate ?? 30));
                $totalCrates += max(0, $balanceEggs) / $perCrate;
            }
        }

        return $totalCrates;
    }

    /**
     * @param  list<int>  $farmIds
     * @param  list<int>  $gradeIds
     */
    protected function rollingDailySaleableCrates(array $farmIds, array $gradeIds): float
    {
        if ($farmIds === [] || $gradeIds === []) {
            return 0.0;
        }

        $activeSaleableCount = EggGrade::query()
            ->where('is_active', true)
            ->where('is_saleable', true)
            ->count();

        $queryGradeIds = $gradeIds;
        if ($activeSaleableCount === 1) {
            /** @var list<int> $allSaleableIds */
            $allSaleableIds = EggGrade::query()
                ->where('is_saleable', true)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            if ($allSaleableIds !== []) {
                $queryGradeIds = $allSaleableIds;
            }
        }

        $since = now()->subDays(13)->toDateString();

        $rows = EggProduction::query()
            ->whereIn('farm_id', $farmIds)
            ->whereIn('egg_grade_id', $queryGradeIds)
            ->whereDate('production_date', '>=', $since)
            ->selectRaw('production_date, SUM(quantity_eggs) as total_eggs')
            ->groupBy('production_date')
            ->get();

        if ($rows->isEmpty()) {
            return 0.0;
        }

        $totalEggs = (int) $rows->sum('total_eggs');
        $activeDays = max(1, $rows->count());
        $perCrate = max(1, (int) SystemSetting::getValue('eggs_per_crate', config('farms.eggs_per_crate', 30)));

        return ($totalEggs / $perCrate) / $activeDays;
    }

    /**
     * @return list<int>
     */
    protected function resolveScopeFarmIds(?int $farmId, BookingScope $scope): array
    {
        if ($scope === BookingScope::SingleFarm && $farmId !== null) {
            return [$farmId];
        }

        /** @var list<int> $ids */
        $ids = Farm::query()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

        return $ids;
    }

    /**
     * @return list<int>
     */
    protected function resolveSaleableGradeIds(?int $eggGradeId): array
    {
        if ($eggGradeId !== null) {
            $grade = EggGrade::query()->whereKey($eggGradeId)->where('is_saleable', true)->first();

            return $grade !== null ? [$grade->id] : [];
        }

        /** @var list<int> $ids */
        $ids = EggGrade::query()
            ->where('is_active', true)
            ->where('is_saleable', true)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        return $ids;
    }
}
