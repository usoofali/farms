<?php

namespace App\Services;

use App\Enums\AllocationStatus;
use App\Enums\InventoryCategory;
use App\Enums\InventoryTransactionType;
use App\Enums\MortalityType;
use App\Enums\SaleStatus;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\Expense;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\MortalityRecord;
use App\Models\Procurement;
use App\Models\ProcurementPayment;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SystemSetting;

class KpiCalculationService
{
    /**
     * Calculate poultry production, mortality, feed efficiency, and income-expenditure summary.
     *
     * @param  list<int>  $farmIds
     * @return array<string, mixed>
     */
    public function farmSummary(array $farmIds, int $days = 30): array
    {
        if ($farmIds === []) {
            return $this->emptySummary($days);
        }

        $since = now()->subDays(max(0, $days - 1))->toDateString();
        $today = now()->toDateString();
        $perCrate = max(1, (int) SystemSetting::getValue('eggs_per_crate', config('farms.eggs_per_crate', 30)));

        $activeAllocations = FlockAllocation::query()
            ->whereIn('farm_id', $farmIds)
            ->where('status', AllocationStatus::Active->value)
            ->get(['initial_quantity', 'current_population']);

        $liveBirds = (int) $activeAllocations->sum('current_population');
        $initialBirds = (int) $activeAllocations->sum('initial_quantity');

        $naturalDeaths = (int) MortalityRecord::query()
            ->whereIn('farm_id', $farmIds)
            ->where('type', MortalityType::Mortality->value)
            ->whereDate('record_date', '>=', $since)
            ->sum('quantity');

        $cullings = (int) MortalityRecord::query()
            ->whereIn('farm_id', $farmIds)
            ->where('type', MortalityType::Culling->value)
            ->whereDate('record_date', '>=', $since)
            ->sum('quantity');

        $denominatorBirds = max(1, $liveBirds + $naturalDeaths + $cullings);
        $survivalPct = $initialBirds > 0 ? round(($liveBirds / $initialBirds) * 100, 1) : 100.0;
        $naturalMortalityPct = $liveBirds + $naturalDeaths > 0 ? round(($naturalDeaths / $denominatorBirds) * 100, 2) : 0.0;
        $cullingPct = $liveBirds + $cullings > 0 ? round(($cullings / $denominatorBirds) * 100, 2) : 0.0;

        $grades = EggGrade::query()->get()->keyBy('id');
        $saleableGradeIds = $grades->filter(static fn (EggGrade $g): bool => $g->is_saleable)->keys()->map(static fn (mixed $id): int => (int) $id)->values()->all();

        $todayEggs = (int) EggProduction::query()
            ->whereIn('farm_id', $farmIds)
            ->whereDate('production_date', $today)
            ->sum('quantity_eggs');

        $periodProductions = EggProduction::query()
            ->whereIn('farm_id', $farmIds)
            ->whereDate('production_date', '>=', $since)
            ->get(['production_date', 'egg_grade_id', 'quantity_eggs', 'measured_egg_mass_kg']);

        $periodEggs = 0;
        $saleablePeriodEggs = 0;
        $eggValuePeriod = 0.0;
        $measuredMassKg = 0.0;
        $estimatedMassKg = 0.0;
        $hasAllMeasured = $periodProductions->isNotEmpty();
        $hasAllWeights = $periodProductions->isNotEmpty();
        $prodDates = [];

        foreach ($periodProductions as $prod) {
            $periodEggs += $prod->quantity_eggs;
            $prodDates[$prod->production_date->toDateString()] = true;
            $grade = $grades->get($prod->egg_grade_id);

            if (in_array($prod->egg_grade_id, $saleableGradeIds, true)) {
                $saleablePeriodEggs += $prod->quantity_eggs;
            }

            if ($grade !== null) {
                $eggValuePeriod += ($prod->quantity_eggs / max(1, $grade->eggs_per_crate)) * (float) $grade->default_crate_price;
                if ($grade->default_egg_weight_g !== null) {
                    $estimatedMassKg += ($prod->quantity_eggs * (float) $grade->default_egg_weight_g) / 1000;
                } else {
                    $hasAllWeights = false;
                }
            } else {
                $hasAllWeights = false;
            }

            if ($prod->measured_egg_mass_kg !== null) {
                $measuredMassKg += (float) $prod->measured_egg_mass_kg;
            } else {
                $hasAllMeasured = false;
            }
        }

        $todayCrates = round($todayEggs / $perCrate, 1);
        $periodCrates = round($periodEggs / $perCrate, 1);
        $saleablePeriodCrates = round($saleablePeriodEggs / $perCrate, 1);
        $todayHenDayPct = $liveBirds > 0 ? round(($todayEggs / $liveBirds) * 100, 1) : 0.0;
        $activeDaysLogged = max(1, count($prodDates));
        $periodHenDayPct = ($liveBirds > 0 && $periodEggs > 0)
            ? round(($periodEggs / ($liveBirds * $activeDaysLogged)) * 100, 1)
            : 0.0;

        // Feed issuance vs actual consumption
        $feedItemIds = InventoryItem::query()
            ->whereIn('farm_id', $farmIds)
            ->where('category', InventoryCategory::Feed->value)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $feedStockKg = $feedItemIds !== []
            ? round((float) InventoryItem::query()->whereIn('id', $feedItemIds)->sum('current_stock'), 1)
            : 0.0;

        $feedTransactions = $feedItemIds !== []
            ? InventoryTransaction::query()
                ->whereIn('inventory_item_id', $feedItemIds)
                ->whereIn('type', [InventoryTransactionType::Issue->value, InventoryTransactionType::Consumption->value])
                ->whereDate('transaction_date', '>=', $since)
                ->get(['type', 'quantity_base', 'unit_cost', 'transaction_date'])
            : collect();

        $feedIssuedKg = 0.0;
        $feedConsumedKg = 0.0;
        $feedCostPeriod = 0.0;
        $feedUsed7DaysKg = 0.0;
        $sevenDaysAgo = now()->subDays(6)->toDateString();

        foreach ($feedTransactions as $tx) {
            $qty = abs((float) $tx->quantity_base);
            $feedCostPeriod += $qty * (float) $tx->unit_cost;

            if ($tx->type === InventoryTransactionType::Consumption) {
                $feedConsumedKg += $qty;
            } else {
                $feedIssuedKg += $qty;
            }

            if ($tx->transaction_date->toDateString() >= $sevenDaysAgo) {
                $feedUsed7DaysKg += $qty;
            }
        }

        $effectiveFeedKg = $feedConsumedKg > 0 ? $feedConsumedKg : $feedIssuedKg;
        $feedPerBirdDayGrams = ($liveBirds > 0 && $effectiveFeedKg > 0)
            ? round((($effectiveFeedKg * 1000) / $liveBirds) / max(1, $days), 1)
            : 0.0;

        $feedDaysRemaining = $feedUsed7DaysKg > 0
            ? round($feedStockKg / ($feedUsed7DaysKg / 7), 1)
            : null;

        // FCR guard: measured vs estimated vs insufficient data
        $fcrValue = null;
        $fcrBasis = 'insufficient_data';
        if ($effectiveFeedKg > 0) {
            if ($hasAllMeasured && $measuredMassKg > 0) {
                $fcrValue = round($effectiveFeedKg / $measuredMassKg, 2);
                $fcrBasis = $feedConsumedKg > 0 ? 'measured' : 'estimated_from_feed_issued';
            } elseif ($hasAllWeights && $estimatedMassKg > 0) {
                $fcrValue = round($effectiveFeedKg / $estimatedMassKg, 2);
                $fcrBasis = 'estimated_grade_weights';
            }
        }

        $feedCostCoveragePct = $feedCostPeriod > 0
            ? round(($eggValuePeriod / $feedCostPeriod) * 100, 1)
            : null;

        // Income & Expenditure Summary (honest operational figures)
        $salesBilled = round((float) Sale::query()
            ->whereIn('farm_id', $farmIds)
            ->where('status', '!=', SaleStatus::Cancelled->value)
            ->whereDate('sale_date', '>=', $since)
            ->sum('total_amount'), 2);

        $cashCollected = round((float) SalePayment::query()
            ->whereHas('sale', static fn ($q) => $q->whereIn('farm_id', $farmIds)->where('status', '!=', SaleStatus::Cancelled->value))
            ->whereDate('payment_date', '>=', $since)
            ->sum('amount'), 2);

        $customerReceivables = round((float) Sale::query()
            ->whereIn('farm_id', $farmIds)
            ->where('status', '!=', SaleStatus::Cancelled->value)
            ->sum('balance_due'), 2);

        $purchasesTotal = round((float) Procurement::query()
            ->whereIn('farm_id', $farmIds)
            ->whereDate('purchase_date', '>=', $since)
            ->sum('total_amount'), 2);

        $supplierPaid = round((float) ProcurementPayment::query()
            ->whereHas('procurement', static fn ($q) => $q->whereIn('farm_id', $farmIds))
            ->whereDate('payment_date', '>=', $since)
            ->sum('amount'), 2);

        $supplierPayables = round((float) Procurement::query()
            ->whereIn('farm_id', $farmIds)
            ->sum('balance_due'), 2);

        $expensesTotal = round((float) Expense::query()
            ->whereIn('farm_id', $farmIds)
            ->whereDate('expense_date', '>=', $since)
            ->sum('amount'), 2);

        $netCashFlow = round($cashCollected - $supplierPaid - $expensesTotal, 2);

        return [
            'period_days' => $days,
            'live_birds' => $liveBirds,
            'initial_birds' => $initialBirds,
            'survival_pct' => $survivalPct,
            'natural_deaths' => $naturalDeaths,
            'cullings' => $cullings,
            'natural_mortality_pct' => $naturalMortalityPct,
            'culling_pct' => $cullingPct,
            'today_eggs' => $todayEggs,
            'today_crates' => $todayCrates,
            'today_hen_day_pct' => $todayHenDayPct,
            'period_crates' => $periodCrates,
            'saleable_period_crates' => $saleablePeriodCrates,
            'period_hen_day_pct' => $periodHenDayPct,
            'feed_issued_kg' => round($feedIssuedKg, 1),
            'feed_consumed_kg' => round($feedConsumedKg, 1),
            'feed_per_bird_day_grams' => $feedPerBirdDayGrams,
            'feed_stock_kg' => $feedStockKg,
            'feed_days_remaining' => $feedDaysRemaining,
            'fcr_value' => $fcrValue,
            'fcr_basis' => $fcrBasis,
            'feed_cost_period' => round($feedCostPeriod, 2),
            'egg_value_period' => round($eggValuePeriod, 2),
            'feed_cost_coverage_pct' => $feedCostCoveragePct,
            'income_expenditure' => [
                'sales_billed' => $salesBilled,
                'cash_collected' => $cashCollected,
                'customer_receivables' => $customerReceivables,
                'purchases_total' => $purchasesTotal,
                'supplier_paid' => $supplierPaid,
                'supplier_payables' => $supplierPayables,
                'expenses_total' => $expensesTotal,
                'net_cash_flow' => $netCashFlow,
            ],
        ];
    }

    /**
     * Daily egg crates trend for dashboard bar/line chart.
     *
     * @param  list<int>  $farmIds
     * @return array{labels: list<string>, crates: list<float>}
     */
    public function dailyEggTrend(array $farmIds, int $days = 7): array
    {
        $perCrate = max(1, (int) SystemSetting::getValue('eggs_per_crate', config('farms.eggs_per_crate', 30)));
        $labels = [];
        $crates = [];

        $start = now()->subDays(max(1, $days) - 1)->startOfDay();
        $totalsByDate = [];

        if ($farmIds !== []) {
            $rows = EggProduction::query()
                ->whereIn('farm_id', $farmIds)
                ->whereDate('production_date', '>=', $start->toDateString())
                ->selectRaw('production_date, SUM(quantity_eggs) as total_eggs')
                ->groupBy('production_date')
                ->get();

            foreach ($rows as $row) {
                $dateKey = substr((string) $row->getAttribute('production_date'), 0, 10);
                $totalsByDate[$dateKey] = (int) $row->getAttribute('total_eggs');
            }
        }

        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i);
            $dateKey = $day->toDateString();
            $labels[] = $day->format('D d M');
            $crates[] = round(($totalsByDate[$dateKey] ?? 0) / $perCrate, 1);
        }

        return [
            'labels' => $labels,
            'crates' => $crates,
        ];
    }

    /**
     * Compare KPIs side-by-side across accessible farms (e.g. Gusau vs Anka).
     *
     * @param  list<int>  $farmIds
     * @return list<array<string, mixed>>
     */
    public function farmComparison(array $farmIds, int $days = 30): array
    {
        $farms = Farm::query()
            ->whereIn('id', $farmIds)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'location']);

        $comparison = [];
        foreach ($farms as $farm) {
            $stats = $this->farmSummary([$farm->id], $days);
            $comparison[] = [
                'farm_id' => $farm->id,
                'code' => $farm->code,
                'name' => $farm->name,
                'location' => $farm->location,
                'live_birds' => $stats['live_birds'],
                'today_crates' => $stats['today_crates'],
                'today_hen_day_pct' => $stats['today_hen_day_pct'],
                'period_crates' => $stats['period_crates'],
                'natural_mortality_pct' => $stats['natural_mortality_pct'],
                'feed_days_remaining' => $stats['feed_days_remaining'],
                'cash_collected' => $stats['income_expenditure']['cash_collected'],
                'expenses_total' => $stats['income_expenditure']['expenses_total'],
                'net_cash_flow' => $stats['income_expenditure']['net_cash_flow'],
            ];
        }

        return $comparison;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySummary(int $days): array
    {
        return [
            'period_days' => $days,
            'live_birds' => 0,
            'initial_birds' => 0,
            'survival_pct' => 100.0,
            'natural_deaths' => 0,
            'cullings' => 0,
            'natural_mortality_pct' => 0.0,
            'culling_pct' => 0.0,
            'today_eggs' => 0,
            'today_crates' => 0.0,
            'today_hen_day_pct' => 0.0,
            'period_crates' => 0.0,
            'saleable_period_crates' => 0.0,
            'period_hen_day_pct' => 0.0,
            'feed_issued_kg' => 0.0,
            'feed_consumed_kg' => 0.0,
            'feed_per_bird_day_grams' => 0.0,
            'feed_stock_kg' => 0.0,
            'feed_days_remaining' => null,
            'fcr_value' => null,
            'fcr_basis' => 'insufficient_data',
            'feed_cost_period' => 0.0,
            'egg_value_period' => 0.0,
            'feed_cost_coverage_pct' => null,
            'income_expenditure' => [
                'sales_billed' => 0.0,
                'cash_collected' => 0.0,
                'customer_receivables' => 0.0,
                'purchases_total' => 0.0,
                'supplier_paid' => 0.0,
                'supplier_payables' => 0.0,
                'expenses_total' => 0.0,
                'net_cash_flow' => 0.0,
            ],
        ];
    }
}
