<?php

namespace App\Services;

use App\Enums\HealthRecordType;
use App\Enums\InventoryCategory;
use App\Enums\InventoryTransactionType;
use App\Enums\MortalityType;
use App\Enums\PenStatus;
use App\Models\EggProduction;
use App\Models\HealthRecord;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\MortalityRecord;
use App\Models\Pen;
use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class DailyPenSummaryService
{
    /**
     * Build the per-pen operational summary for a daily, weekly (Mon–Sun), or monthly period.
     *
     * @param  list<int>  $farmIds
     * @return array{
     *     period: string,
     *     range_label: string,
     *     start_date: string,
     *     end_date: string,
     *     date: string,
     *     rows: list<array{
     *         pen_id: int,
     *         farm_id: int,
     *         farm_name: string,
     *         farm_code: string,
     *         pen_name: string,
     *         pen_code: string,
     *         date: string,
     *         age_weeks: int|null,
     *         age_label: string,
     *         total_eggs: int,
     *         fresh_eggs: int,
     *         cracked_eggs: int,
     *         crates_whole: int,
     *         loose_eggs: int,
     *         crates_decimal: float,
     *         opening_birds: int,
     *         natural_dead: int,
     *         culled: int,
     *         mortality_count: int,
     *         remaining_birds: int,
     *         production_pct: float,
     *         feed_bags: float,
     *         feed_kg: float,
     *         drugs: string,
     *         has_entry: bool
     *     }>,
     *     totals: array{
     *         total_eggs: int,
     *         fresh_eggs: int,
     *         cracked_eggs: int,
     *         crates_whole: int,
     *         loose_eggs: int,
     *         crates_decimal: float,
     *         opening_birds: int,
     *         natural_dead: int,
     *         culled: int,
     *         mortality_count: int,
     *         remaining_birds: int,
     *         production_pct: float,
     *         feed_bags: float,
     *         feed_kg: float,
     *         feed_balance_bags: float
     *     }
     * }
     */
    public function forPeriod(array $farmIds, string $period, string $anchorDate): array
    {
        $normalized = in_array($period, ['daily', 'weekly', 'monthly'], true) ? $period : 'daily';
        $carbon = Carbon::parse($anchorDate)->startOfDay();

        if ($normalized === 'daily') {
            $single = $this->forDate($farmIds, $carbon->toDateString());

            return [
                'period' => 'daily',
                'range_label' => $carbon->toDateString(),
                'start_date' => $carbon->toDateString(),
                'end_date' => $carbon->toDateString(),
                'date' => $single['date'],
                'rows' => $single['rows'],
                'totals' => $single['totals'],
            ];
        }

        if ($normalized === 'weekly') {
            $start = $carbon->copy()->startOfWeek();
            $end = $carbon->copy()->endOfWeek();
            $rangeLabel = $start->format('d M').' – '.$end->format('d M Y');
        } else {
            $start = $carbon->copy()->startOfMonth();
            $end = $carbon->copy()->endOfMonth();
            $rangeLabel = $carbon->format('F Y');
        }

        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        if ($farmIds === []) {
            return [
                'period' => $normalized,
                'range_label' => $rangeLabel,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'date' => $startDate,
                'rows' => [],
                'totals' => $this->emptyTotals(),
            ];
        }

        $data = $this->collectData($farmIds, $startDate, $endDate);
        $ageAsOf = $endDate < now()->toDateString() ? $endDate : now()->toDateString();
        $rows = [];

        foreach ($data['pens'] as $pen) {
            $hasActivity = $this->penHasActivityInRange($pen->id, $data['active_keys']);
            if (! $hasActivity && ($pen->status !== PenStatus::Active || $pen->current_population <= 0)) {
                continue;
            }

            $rows[] = $this->buildPeriodRow($pen, $startDate, $endDate, $rangeLabel, $ageAsOf, $data);
        }

        $totals = $this->summarizeRows($rows, $data['farm_feed_balance_bags'], $data['per_crate'], $data['eggs_by_key'], $data['mortality_by_pen']);

        return [
            'period' => $normalized,
            'range_label' => $rangeLabel,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'date' => $startDate,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Build the per-pen daily operational summary for a single date across the selected farms.
     *
     * @param  list<int>  $farmIds
     * @return array{
     *     date: string,
     *     rows: list<array{
     *         pen_id: int,
     *         farm_id: int,
     *         farm_name: string,
     *         farm_code: string,
     *         pen_name: string,
     *         pen_code: string,
     *         date: string,
     *         age_weeks: int|null,
     *         age_label: string,
     *         total_eggs: int,
     *         fresh_eggs: int,
     *         cracked_eggs: int,
     *         crates_whole: int,
     *         loose_eggs: int,
     *         crates_decimal: float,
     *         opening_birds: int,
     *         natural_dead: int,
     *         culled: int,
     *         mortality_count: int,
     *         remaining_birds: int,
     *         production_pct: float,
     *         feed_bags: float,
     *         feed_kg: float,
     *         drugs: string,
     *         has_entry: bool
     *     }>,
     *     totals: array{
     *         total_eggs: int,
     *         fresh_eggs: int,
     *         cracked_eggs: int,
     *         crates_whole: int,
     *         loose_eggs: int,
     *         crates_decimal: float,
     *         opening_birds: int,
     *         natural_dead: int,
     *         culled: int,
     *         mortality_count: int,
     *         remaining_birds: int,
     *         production_pct: float,
     *         feed_bags: float,
     *         feed_kg: float,
     *         feed_balance_bags: float
     *     }
     * }
     */
    public function forDate(array $farmIds, string $date): array
    {
        if ($farmIds === []) {
            return [
                'date' => $date,
                'rows' => [],
                'totals' => $this->emptyTotals(),
            ];
        }

        $data = $this->collectData($farmIds, $date, $date);
        $rows = [];

        foreach ($data['pens'] as $pen) {
            $key = "{$date}|{$pen->id}";
            $hasActivity = isset($data['active_keys'][$key]);

            if (! $hasActivity && ($pen->status !== PenStatus::Active || $pen->current_population <= 0)) {
                continue;
            }

            $rows[] = $this->buildDailyRow($pen, $date, $data);
        }

        $totals = $this->summarizeSingleDateRows($rows, $data['farm_feed_balance_bags'], $data['per_crate']);

        return [
            'date' => $date,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Build daily per-pen summaries across a date range for Reports (CSV/PDF/Web).
     *
     * @param  list<int>  $farmIds
     * @return array{
     *     rows: list<array{
     *         pen_id: int,
     *         farm_id: int,
     *         farm_name: string,
     *         farm_code: string,
     *         pen_name: string,
     *         pen_code: string,
     *         date: string,
     *         age_weeks: int|null,
     *         age_label: string,
     *         total_eggs: int,
     *         fresh_eggs: int,
     *         cracked_eggs: int,
     *         crates_whole: int,
     *         loose_eggs: int,
     *         crates_decimal: float,
     *         opening_birds: int,
     *         natural_dead: int,
     *         culled: int,
     *         mortality_count: int,
     *         remaining_birds: int,
     *         production_pct: float,
     *         feed_bags: float,
     *         feed_kg: float,
     *         drugs: string,
     *         has_entry: bool
     *     }>,
     *     totals: array{
     *         total_eggs: int,
     *         fresh_eggs: int,
     *         cracked_eggs: int,
     *         crates_whole: int,
     *         loose_eggs: int,
     *         crates_decimal: float,
     *         avg_production_pct: float,
     *         natural_dead: int,
     *         culled: int,
     *         mortality_count: int,
     *         current_remaining_birds: int,
     *         feed_bags: float,
     *         feed_kg: float,
     *         feed_balance_bags: float
     *     }
     * }
     */
    public function forDateRange(array $farmIds, string $from, string $to): array
    {
        if ($farmIds === []) {
            return [
                'rows' => [],
                'totals' => $this->emptyRangeTotals(),
            ];
        }

        if ($from === $to) {
            $single = $this->forDate($farmIds, $from);
            $currentLiveBirds = (int) Pen::query()
                ->whereIn('farm_id', $farmIds)
                ->where('status', PenStatus::Active->value)
                ->sum('current_population');

            return [
                'rows' => $single['rows'],
                'totals' => [
                    'total_eggs' => $single['totals']['total_eggs'],
                    'fresh_eggs' => $single['totals']['fresh_eggs'],
                    'cracked_eggs' => $single['totals']['cracked_eggs'],
                    'crates_whole' => $single['totals']['crates_whole'],
                    'loose_eggs' => $single['totals']['loose_eggs'],
                    'crates_decimal' => $single['totals']['crates_decimal'],
                    'avg_production_pct' => $single['totals']['production_pct'],
                    'natural_dead' => $single['totals']['natural_dead'],
                    'culled' => $single['totals']['culled'],
                    'mortality_count' => $single['totals']['mortality_count'],
                    'current_remaining_birds' => $currentLiveBirds,
                    'feed_bags' => $single['totals']['feed_bags'],
                    'feed_kg' => $single['totals']['feed_kg'],
                    'feed_balance_bags' => $single['totals']['feed_balance_bags'],
                ],
            ];
        }

        $data = $this->collectData($farmIds, $from, $to);
        $pensById = $data['pens']->keyBy('id');
        $rows = [];

        foreach ($data['active_keys'] as $pair) {
            $pen = $pensById->get($pair['pen_id']);
            if ($pen === null) {
                continue;
            }

            $rows[] = $this->buildDailyRow($pen, $pair['date'], $data);
        }

        usort($rows, static function (array $a, array $b): int {
            $dateCmp = strcmp($b['date'], $a['date']);
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            $nameCmp = strcmp($a['pen_name'], $b['pen_name']);

            return $nameCmp !== 0 ? $nameCmp : strcmp($a['pen_code'], $b['pen_code']);
        });

        return [
            'rows' => $rows,
            'totals' => $this->summarizeRangeRows($rows, $data),
        ];
    }

    /**
     * Build weekly (Mon–Sun) or monthly grouped pen summaries across a date range for Reports.
     *
     * @param  list<int>  $farmIds
     * @return array{
     *     rows: list<array{
     *         pen_id: int,
     *         farm_id: int,
     *         farm_name: string,
     *         farm_code: string,
     *         pen_name: string,
     *         pen_code: string,
     *         date: string,
     *         age_weeks: int|null,
     *         age_label: string,
     *         total_eggs: int,
     *         fresh_eggs: int,
     *         cracked_eggs: int,
     *         crates_whole: int,
     *         loose_eggs: int,
     *         crates_decimal: float,
     *         opening_birds: int,
     *         natural_dead: int,
     *         culled: int,
     *         mortality_count: int,
     *         remaining_birds: int,
     *         production_pct: float,
     *         feed_bags: float,
     *         feed_kg: float,
     *         drugs: string,
     *         has_entry: bool
     *     }>,
     *     totals: array{
     *         total_eggs: int,
     *         fresh_eggs: int,
     *         cracked_eggs: int,
     *         crates_whole: int,
     *         loose_eggs: int,
     *         crates_decimal: float,
     *         avg_production_pct: float,
     *         natural_dead: int,
     *         culled: int,
     *         mortality_count: int,
     *         current_remaining_birds: int,
     *         feed_bags: float,
     *         feed_kg: float,
     *         feed_balance_bags: float
     *     }
     * }
     */
    public function forGroupedDateRange(array $farmIds, string $from, string $to, string $period): array
    {
        if ($farmIds === []) {
            return [
                'rows' => [],
                'totals' => $this->emptyRangeTotals(),
            ];
        }

        $isWeekly = $period === 'weekly';
        $data = $this->collectData($farmIds, $from, $to);
        $pensById = $data['pens']->keyBy('id');

        /** @var array<string, array{start: string, end: string, label: string, pen_id: int}> $buckets */
        $buckets = [];
        $today = now()->toDateString();

        foreach ($data['active_keys'] as $pair) {
            $penId = $pair['pen_id'];
            if (! $pensById->has($penId)) {
                continue;
            }

            $c = Carbon::parse($pair['date'])->startOfDay();
            if ($isWeekly) {
                $bStart = $c->copy()->startOfWeek();
                $bEnd = $c->copy()->endOfWeek();
                $bLabel = $bStart->format('d M').' – '.$bEnd->format('d M Y');
            } else {
                $bStart = $c->copy()->startOfMonth();
                $bEnd = $c->copy()->endOfMonth();
                $bLabel = $c->format('F Y');
            }

            $bucketKey = $bStart->toDateString()."|{$penId}";
            if (! isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = [
                    'start' => $bStart->toDateString(),
                    'end' => $bEnd->toDateString(),
                    'label' => $bLabel,
                    'pen_id' => $penId,
                ];
            }
        }

        $rows = [];
        foreach ($buckets as $bucket) {
            $pen = $pensById->get($bucket['pen_id']);
            if ($pen === null) {
                continue;
            }

            $ageAsOf = $bucket['end'] < $today ? $bucket['end'] : $today;
            $rows[] = $this->buildPeriodRow($pen, $bucket['start'], $bucket['end'], $bucket['label'], $ageAsOf, $data);
        }

        usort($rows, static function (array $a, array $b): int {
            $dateCmp = strcmp($b['date'], $a['date']);
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            $nameCmp = strcmp($a['pen_name'], $b['pen_name']);

            return $nameCmp !== 0 ? $nameCmp : strcmp($a['pen_code'], $b['pen_code']);
        });

        return [
            'rows' => $rows,
            'totals' => $this->summarizeRangeRows($rows, $data),
        ];
    }

    /**
     * @param  list<int>  $farmIds
     * @return array{
     *     per_crate: int,
     *     pens: Collection<int, Pen>,
     *     farm_feed_balance_bags: array<int, float>,
     *     eggs_by_key: array<string, array{total: int, fresh: int, cracked: int}>,
     *     mortality_by_key: array<string, array{dead: int, culled: int}>,
     *     mortality_by_pen: array<int, list<array{date: string, qty: int}>>,
     *     feed_by_key: array<string, array{bags: float, kg: float}>,
     *     drugs_by_key: array<string, string>,
     *     active_keys: array<string, array{date: string, pen_id: int}>
     * }
     */
    private function collectData(array $farmIds, string $from, string $to): array
    {
        $perCrate = max(1, (int) SystemSetting::getValue('eggs_per_crate', config('farms.eggs_per_crate', 30)));

        $pens = Pen::query()
            ->with(['farm:id,code,name', 'activeAllocations.batch:id,batch_code,hatch_date'])
            ->whereIn('farm_id', $farmIds)
            ->orderBy('name')
            ->orderBy('code')
            ->get();

        $activeKeys = [];

        // 1. Egg production in range
        $eggsByKey = [];
        $eggRecords = EggProduction::query()
            ->with('grade:id,is_saleable')
            ->whereIn('farm_id', $farmIds)
            ->whereDate('production_date', '>=', $from)
            ->whereDate('production_date', '<=', $to)
            ->get(['pen_id', 'egg_grade_id', 'production_date', 'quantity_eggs']);

        foreach ($eggRecords as $rec) {
            $dateStr = $rec->production_date->toDateString();
            $penId = (int) $rec->pen_id;
            $key = "{$dateStr}|{$penId}";
            $activeKeys[$key] = ['date' => $dateStr, 'pen_id' => $penId];

            if (! isset($eggsByKey[$key])) {
                $eggsByKey[$key] = ['total' => 0, 'fresh' => 0, 'cracked' => 0];
            }

            $qty = (int) $rec->quantity_eggs;
            $eggsByKey[$key]['total'] += $qty;

            if ($rec->grade->is_saleable) {
                $eggsByKey[$key]['fresh'] += $qty;
            } else {
                $eggsByKey[$key]['cracked'] += $qty;
            }
        }

        // 2. Mortality from $from onward (allows exact historical remaining_birds calculation)
        $mortalityByKey = [];
        $mortalityByPen = [];
        $mortalityRecords = MortalityRecord::query()
            ->whereIn('farm_id', $farmIds)
            ->whereNotNull('pen_id')
            ->whereDate('record_date', '>=', $from)
            ->get(['pen_id', 'record_date', 'type', 'quantity']);

        foreach ($mortalityRecords as $rec) {
            $penId = (int) $rec->pen_id;
            $dateStr = $rec->record_date->toDateString();
            $qty = (int) $rec->quantity;

            $mortalityByPen[$penId][] = ['date' => $dateStr, 'qty' => $qty];

            if ($dateStr <= $to) {
                $key = "{$dateStr}|{$penId}";
                $activeKeys[$key] = ['date' => $dateStr, 'pen_id' => $penId];

                if (! isset($mortalityByKey[$key])) {
                    $mortalityByKey[$key] = ['dead' => 0, 'culled' => 0];
                }

                if ($rec->type === MortalityType::Culling) {
                    $mortalityByKey[$key]['culled'] += $qty;
                } else {
                    $mortalityByKey[$key]['dead'] += $qty;
                }
            }
        }

        // 3. Feed items, farm store balances in bags, and daily pen feed transactions
        $feedItems = InventoryItem::query()
            ->whereIn('farm_id', $farmIds)
            ->where('category', InventoryCategory::Feed->value)
            ->get(['id', 'farm_id', 'default_pack_unit', 'pack_weight_kg', 'current_stock', 'is_active']);

        /** @var array<int, float> $packWeightByItem */
        $packWeightByItem = [];
        /** @var array<int, float> $farmFeedBalanceBags */
        $farmFeedBalanceBags = [];

        foreach ($farmIds as $fId) {
            $farmFeedBalanceBags[$fId] = 0.0;
        }

        foreach ($feedItems as $item) {
            $defaultWeight = match ($item->default_pack_unit) {
                'bag_50kg' => 50.0,
                default => 25.0,
            };
            $packWeight = max(1.0, (float) ($item->pack_weight_kg ?? $defaultWeight));
            $packWeightByItem[$item->id] = $packWeight;

            if ($item->is_active) {
                $farmFeedBalanceBags[$item->farm_id] = ($farmFeedBalanceBags[$item->farm_id] ?? 0.0)
                    + ((float) $item->current_stock / $packWeight);
            }
        }

        /** @var list<int> $feedItemIds */
        $feedItemIds = array_values($feedItems->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
        $feedGrouped = [];

        if ($feedItemIds !== []) {
            $feedTxs = InventoryTransaction::query()
                ->whereIn('inventory_item_id', $feedItemIds)
                ->whereNotNull('pen_id')
                ->whereIn('type', [InventoryTransactionType::Issue->value, InventoryTransactionType::Consumption->value])
                ->whereDate('transaction_date', '>=', $from)
                ->whereDate('transaction_date', '<=', $to)
                ->get(['inventory_item_id', 'pen_id', 'type', 'input_quantity', 'input_unit', 'quantity_base', 'transaction_date']);

            foreach ($feedTxs as $tx) {
                $dateStr = $tx->transaction_date->toDateString();
                $penId = (int) $tx->pen_id;
                $key = "{$dateStr}|{$penId}";
                $activeKeys[$key] = ['date' => $dateStr, 'pen_id' => $penId];

                if (! isset($feedGrouped[$key])) {
                    $feedGrouped[$key] = ['consumption' => [], 'issue' => []];
                }

                if ($tx->type === InventoryTransactionType::Consumption) {
                    $feedGrouped[$key]['consumption'][] = $tx;
                } else {
                    $feedGrouped[$key]['issue'][] = $tx;
                }
            }
        }

        $feedByKey = [];
        foreach ($feedGrouped as $key => $buckets) {
            $txs = $buckets['consumption'] !== [] ? $buckets['consumption'] : $buckets['issue'];
            $bags = 0.0;
            $kgTotal = 0.0;

            foreach ($txs as $tx) {
                $kg = abs((float) $tx->quantity_base);
                $kgTotal += $kg;
                $unit = strtolower(trim($tx->input_unit));
                $packWeight = $packWeightByItem[$tx->inventory_item_id] ?? 25.0;

                if (in_array($unit, ['bag_25kg', 'bag_50kg', 'bag', 'pack'], true)) {
                    $bags += abs((float) $tx->input_quantity);
                } else {
                    $bags += $kg / $packWeight;
                }
            }

            $feedByKey[$key] = [
                'bags' => round($bags, 2),
                'kg' => round($kgTotal, 1),
            ];
        }

        // 4. Drugs / medications taken
        $drugsGrouped = [];
        $healthRecords = HealthRecord::query()
            ->whereIn('farm_id', $farmIds)
            ->whereNotNull('pen_id')
            ->whereDate('record_date', '>=', $from)
            ->whereDate('record_date', '<=', $to)
            ->where(static function ($q): void {
                $q->where(static function ($sub): void {
                    $sub->whereNotNull('medication_name')
                        ->where('medication_name', '!=', '');
                })->orWhereIn('type', [HealthRecordType::Medication->value, HealthRecordType::Treatment->value]);
            })
            ->get(['pen_id', 'record_date', 'medication_name', 'title', 'dosage']);

        foreach ($healthRecords as $rec) {
            $name = trim((string) ($rec->medication_name ?: $rec->title));
            if ($name === '') {
                continue;
            }

            $dosage = trim((string) ($rec->dosage ?? ''));
            $label = $dosage !== '' ? "{$name} ({$dosage})" : $name;

            $dateStr = $rec->record_date->toDateString();
            $penId = (int) $rec->pen_id;
            $key = "{$dateStr}|{$penId}";
            $activeKeys[$key] = ['date' => $dateStr, 'pen_id' => $penId];

            $drugsGrouped[$key][$label] = true;
        }

        $drugsByKey = [];
        foreach ($drugsGrouped as $key => $labels) {
            $drugsByKey[$key] = implode(', ', array_keys($labels));
        }

        return [
            'per_crate' => $perCrate,
            'pens' => $pens,
            'farm_feed_balance_bags' => $farmFeedBalanceBags,
            'eggs_by_key' => $eggsByKey,
            'mortality_by_key' => $mortalityByKey,
            'mortality_by_pen' => $mortalityByPen,
            'feed_by_key' => $feedByKey,
            'drugs_by_key' => $drugsByKey,
            'active_keys' => $activeKeys,
        ];
    }

    /**
     * Compute bird age in weeks for a pen as of a given date.
     *
     * @return array{age_weeks: int|null, age_label: string}
     */
    private function resolvePenAge(Pen $pen, string $asOfDate): array
    {
        $allocations = $pen->activeAllocations
            ->filter(static fn ($alloc): bool => (int) $alloc->current_population > 0)
            ->sortByDesc('current_population')
            ->values();

        if ($allocations->isEmpty()) {
            return [
                'age_weeks' => null,
                'age_label' => '—',
            ];
        }

        $target = Carbon::parse($asOfDate)->startOfDay();
        $weekNumbers = [];

        foreach ($allocations as $alloc) {
            $days = max(0, (int) $alloc->batch->hatch_date->startOfDay()->diffInDays($target, false));
            $weekNumbers[] = intdiv($days, 7);
        }

        $primaryWeeks = $weekNumbers[0];
        $uniqueWeeks = array_values(array_unique($weekNumbers));

        $label = implode(' / ', array_map(
            static fn (int $w): string => "Week {$w}",
            $uniqueWeeks,
        ));

        return [
            'age_weeks' => $primaryWeeks,
            'age_label' => $label,
        ];
    }

    /**
     * @param  array<string, array{date: string, pen_id: int}>  $activeKeys
     */
    private function penHasActivityInRange(int $penId, array $activeKeys): bool
    {
        foreach ($activeKeys as $pair) {
            if ($pair['pen_id'] === $penId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{
     *     per_crate: int,
     *     pens: Collection<int, Pen>,
     *     farm_feed_balance_bags: array<int, float>,
     *     eggs_by_key: array<string, array{total: int, fresh: int, cracked: int}>,
     *     mortality_by_key: array<string, array{dead: int, culled: int}>,
     *     mortality_by_pen: array<int, list<array{date: string, qty: int}>>,
     *     feed_by_key: array<string, array{bags: float, kg: float}>,
     *     drugs_by_key: array<string, string>,
     *     active_keys: array<string, array{date: string, pen_id: int}>
     * }  $data
     * @return array{
     *     pen_id: int,
     *     farm_id: int,
     *     farm_name: string,
     *     farm_code: string,
     *     pen_name: string,
     *     pen_code: string,
     *     date: string,
     *     age_weeks: int|null,
     *     age_label: string,
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     crates_whole: int,
     *     loose_eggs: int,
     *     crates_decimal: float,
     *     opening_birds: int,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     remaining_birds: int,
     *     production_pct: float,
     *     feed_bags: float,
     *     feed_kg: float,
     *     drugs: string,
     *     has_entry: bool
     * }
     */
    private function buildDailyRow(Pen $pen, string $date, array $data): array
    {
        $perCrate = $data['per_crate'];
        $key = "{$date}|{$pen->id}";

        $eggs = $data['eggs_by_key'][$key] ?? ['total' => 0, 'fresh' => 0, 'cracked' => 0];
        $mort = $data['mortality_by_key'][$key] ?? ['dead' => 0, 'culled' => 0];
        $feed = $data['feed_by_key'][$key] ?? ['bags' => 0.0, 'kg' => 0.0];
        $drugs = $data['drugs_by_key'][$key] ?? '';

        $deathsAfter = 0;
        foreach ($data['mortality_by_pen'][$pen->id] ?? [] as $entry) {
            if ($entry['date'] > $date) {
                $deathsAfter += $entry['qty'];
            }
        }

        $naturalDead = $mort['dead'];
        $culled = $mort['culled'];
        $mortalityCount = $naturalDead + $culled;
        $remainingBirds = (int) $pen->current_population + $deathsAfter;
        $openingBirds = $remainingBirds + $mortalityCount;

        $totalEggs = $eggs['total'];
        $productionPct = $openingBirds > 0 ? round(($totalEggs / $openingBirds) * 100, 1) : 0.0;
        $age = $this->resolvePenAge($pen, $date);

        return [
            'pen_id' => $pen->id,
            'farm_id' => $pen->farm_id,
            'farm_name' => $pen->farm->name,
            'farm_code' => $pen->farm->code,
            'pen_name' => $pen->name,
            'pen_code' => $pen->code,
            'date' => $date,
            'age_weeks' => $age['age_weeks'],
            'age_label' => $age['age_label'],
            'total_eggs' => $totalEggs,
            'fresh_eggs' => $eggs['fresh'],
            'cracked_eggs' => $eggs['cracked'],
            'crates_whole' => intdiv($totalEggs, $perCrate),
            'loose_eggs' => $totalEggs % $perCrate,
            'crates_decimal' => round($totalEggs / $perCrate, 1),
            'opening_birds' => $openingBirds,
            'natural_dead' => $naturalDead,
            'culled' => $culled,
            'mortality_count' => $mortalityCount,
            'remaining_birds' => $remainingBirds,
            'production_pct' => $productionPct,
            'feed_bags' => $feed['bags'],
            'feed_kg' => $feed['kg'],
            'drugs' => $drugs,
            'has_entry' => $totalEggs > 0 || $feed['kg'] > 0.0 || $mortalityCount > 0 || $drugs !== '',
        ];
    }

    /**
     * @param  array{
     *     per_crate: int,
     *     pens: Collection<int, Pen>,
     *     farm_feed_balance_bags: array<int, float>,
     *     eggs_by_key: array<string, array{total: int, fresh: int, cracked: int}>,
     *     mortality_by_key: array<string, array{dead: int, culled: int}>,
     *     mortality_by_pen: array<int, list<array{date: string, qty: int}>>,
     *     feed_by_key: array<string, array{bags: float, kg: float}>,
     *     drugs_by_key: array<string, string>,
     *     active_keys: array<string, array{date: string, pen_id: int}>
     * }  $data
     * @return array{
     *     pen_id: int,
     *     farm_id: int,
     *     farm_name: string,
     *     farm_code: string,
     *     pen_name: string,
     *     pen_code: string,
     *     date: string,
     *     age_weeks: int|null,
     *     age_label: string,
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     crates_whole: int,
     *     loose_eggs: int,
     *     crates_decimal: float,
     *     opening_birds: int,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     remaining_birds: int,
     *     production_pct: float,
     *     feed_bags: float,
     *     feed_kg: float,
     *     drugs: string,
     *     has_entry: bool
     * }
     */
    private function buildPeriodRow(
        Pen $pen,
        string $startDate,
        string $endDate,
        string $rangeLabel,
        string $ageAsOf,
        array $data,
    ): array {
        $perCrate = $data['per_crate'];
        $totalEggs = 0;
        $freshEggs = 0;
        $crackedEggs = 0;
        $naturalDead = 0;
        $culled = 0;
        $feedBags = 0.0;
        $feedKg = 0.0;
        $drugSet = [];
        $loggedBirdDays = 0;

        foreach ($data['active_keys'] as $key => $pair) {
            if ($pair['pen_id'] !== $pen->id) {
                continue;
            }
            $d = $pair['date'];
            if ($d < $startDate || $d > $endDate) {
                continue;
            }

            if (isset($data['eggs_by_key'][$key])) {
                $totalEggs += $data['eggs_by_key'][$key]['total'];
                $freshEggs += $data['eggs_by_key'][$key]['fresh'];
                $crackedEggs += $data['eggs_by_key'][$key]['cracked'];

                // Compute opening birds on this logged day for weighted production %
                $deathsAfterDay = 0;
                $dayMort = ($data['mortality_by_key'][$key]['dead'] ?? 0) + ($data['mortality_by_key'][$key]['culled'] ?? 0);
                foreach ($data['mortality_by_pen'][$pen->id] ?? [] as $entry) {
                    if ($entry['date'] > $d) {
                        $deathsAfterDay += $entry['qty'];
                    }
                }
                $loggedBirdDays += ((int) $pen->current_population + $deathsAfterDay + $dayMort);
            }

            if (isset($data['mortality_by_key'][$key])) {
                $naturalDead += $data['mortality_by_key'][$key]['dead'];
                $culled += $data['mortality_by_key'][$key]['culled'];
            }

            if (isset($data['feed_by_key'][$key])) {
                $feedBags += $data['feed_by_key'][$key]['bags'];
                $feedKg += $data['feed_by_key'][$key]['kg'];
            }

            if (! empty($data['drugs_by_key'][$key])) {
                foreach (explode(', ', $data['drugs_by_key'][$key]) as $drug) {
                    $trimmed = trim($drug);
                    if ($trimmed !== '') {
                        $drugSet[$trimmed] = true;
                    }
                }
            }
        }

        $deathsAfterEnd = 0;
        foreach ($data['mortality_by_pen'][$pen->id] ?? [] as $entry) {
            if ($entry['date'] > $endDate) {
                $deathsAfterEnd += $entry['qty'];
            }
        }

        $mortalityCount = $naturalDead + $culled;
        $remainingBirds = (int) $pen->current_population + $deathsAfterEnd;
        $openingBirds = $remainingBirds + $mortalityCount;
        $productionPct = $loggedBirdDays > 0 ? round(($totalEggs / $loggedBirdDays) * 100, 1) : 0.0;
        $age = $this->resolvePenAge($pen, $ageAsOf);

        return [
            'pen_id' => $pen->id,
            'farm_id' => $pen->farm_id,
            'farm_name' => $pen->farm->name,
            'farm_code' => $pen->farm->code,
            'pen_name' => $pen->name,
            'pen_code' => $pen->code,
            'date' => $rangeLabel,
            'age_weeks' => $age['age_weeks'],
            'age_label' => $age['age_label'],
            'total_eggs' => $totalEggs,
            'fresh_eggs' => $freshEggs,
            'cracked_eggs' => $crackedEggs,
            'crates_whole' => intdiv($totalEggs, $perCrate),
            'loose_eggs' => $totalEggs % $perCrate,
            'crates_decimal' => round($totalEggs / $perCrate, 1),
            'opening_birds' => $openingBirds,
            'natural_dead' => $naturalDead,
            'culled' => $culled,
            'mortality_count' => $mortalityCount,
            'remaining_birds' => $remainingBirds,
            'production_pct' => $productionPct,
            'feed_bags' => round($feedBags, 2),
            'feed_kg' => round($feedKg, 1),
            'drugs' => implode(', ', array_keys($drugSet)),
            'has_entry' => $totalEggs > 0 || $feedKg > 0.0 || $mortalityCount > 0 || $drugSet !== [],
        ];
    }

    /**
     * @param  list<array{
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     opening_birds: int,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     remaining_birds: int,
     *     feed_bags: float,
     *     feed_kg: float,
     *     production_pct: float
     * }>  $rows
     * @param  array<int, float>  $farmFeedBalanceBags
     * @param  array<string, array{total: int, fresh: int, cracked: int}>  $eggsByKey
     * @param  array<int, list<array{date: string, qty: int}>>  $mortalityByPen
     * @return array{
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     crates_whole: int,
     *     loose_eggs: int,
     *     crates_decimal: float,
     *     opening_birds: int,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     remaining_birds: int,
     *     production_pct: float,
     *     feed_bags: float,
     *     feed_kg: float,
     *     feed_balance_bags: float
     * }
     */
    private function summarizeRows(
        array $rows,
        array $farmFeedBalanceBags,
        int $perCrate,
        array $eggsByKey,
        array $mortalityByPen,
    ): array {
        unset($eggsByKey, $mortalityByPen);

        $totals = $this->emptyTotals();
        $sumEggs = 0;
        $sumFresh = 0;
        $sumCracked = 0;
        $sumOpening = 0;
        $sumDead = 0;
        $sumCulled = 0;
        $sumMortality = 0;
        $sumRemaining = 0;
        $sumFeedBags = 0.0;
        $sumFeedKg = 0.0;
        $pctSum = 0.0;
        $pctCount = 0;

        foreach ($rows as $row) {
            $sumEggs += $row['total_eggs'];
            $sumFresh += $row['fresh_eggs'];
            $sumCracked += $row['cracked_eggs'];
            $sumOpening += $row['opening_birds'];
            $sumDead += $row['natural_dead'];
            $sumCulled += $row['culled'];
            $sumMortality += $row['mortality_count'];
            $sumRemaining += $row['remaining_birds'];
            $sumFeedBags += $row['feed_bags'];
            $sumFeedKg += $row['feed_kg'];

            if ($row['total_eggs'] > 0 && $row['opening_birds'] > 0) {
                $pctSum += $row['production_pct'];
                $pctCount++;
            }
        }

        $totals['total_eggs'] = $sumEggs;
        $totals['fresh_eggs'] = $sumFresh;
        $totals['cracked_eggs'] = $sumCracked;
        $totals['crates_whole'] = intdiv($sumEggs, $perCrate);
        $totals['loose_eggs'] = $sumEggs % $perCrate;
        $totals['crates_decimal'] = round($sumEggs / $perCrate, 1);
        $totals['opening_birds'] = $sumOpening;
        $totals['natural_dead'] = $sumDead;
        $totals['culled'] = $sumCulled;
        $totals['mortality_count'] = $sumMortality;
        $totals['remaining_birds'] = $sumRemaining;
        $totals['production_pct'] = $pctCount > 0 ? round($pctSum / $pctCount, 1) : 0.0;
        $totals['feed_bags'] = round($sumFeedBags, 2);
        $totals['feed_kg'] = round($sumFeedKg, 1);
        $totals['feed_balance_bags'] = round(array_sum($farmFeedBalanceBags), 1);

        return $totals;
    }

    /**
     * @param  list<array{
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     opening_birds: int,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     remaining_birds: int,
     *     feed_bags: float,
     *     feed_kg: float
     * }>  $rows
     * @param  array<int, float>  $farmFeedBalanceBags
     * @return array{
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     crates_whole: int,
     *     loose_eggs: int,
     *     crates_decimal: float,
     *     opening_birds: int,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     remaining_birds: int,
     *     production_pct: float,
     *     feed_bags: float,
     *     feed_kg: float,
     *     feed_balance_bags: float
     * }
     */
    private function summarizeSingleDateRows(array $rows, array $farmFeedBalanceBags, int $perCrate): array
    {
        $totals = $this->emptyTotals();
        $sumEggs = 0;
        $sumFresh = 0;
        $sumCracked = 0;
        $sumOpening = 0;
        $sumDead = 0;
        $sumCulled = 0;
        $sumMortality = 0;
        $sumRemaining = 0;
        $sumFeedBags = 0.0;
        $sumFeedKg = 0.0;

        foreach ($rows as $row) {
            $sumEggs += $row['total_eggs'];
            $sumFresh += $row['fresh_eggs'];
            $sumCracked += $row['cracked_eggs'];
            $sumOpening += $row['opening_birds'];
            $sumDead += $row['natural_dead'];
            $sumCulled += $row['culled'];
            $sumMortality += $row['mortality_count'];
            $sumRemaining += $row['remaining_birds'];
            $sumFeedBags += $row['feed_bags'];
            $sumFeedKg += $row['feed_kg'];
        }

        $totals['total_eggs'] = $sumEggs;
        $totals['fresh_eggs'] = $sumFresh;
        $totals['cracked_eggs'] = $sumCracked;
        $totals['crates_whole'] = intdiv($sumEggs, $perCrate);
        $totals['loose_eggs'] = $sumEggs % $perCrate;
        $totals['crates_decimal'] = round($sumEggs / $perCrate, 1);
        $totals['opening_birds'] = $sumOpening;
        $totals['natural_dead'] = $sumDead;
        $totals['culled'] = $sumCulled;
        $totals['mortality_count'] = $sumMortality;
        $totals['remaining_birds'] = $sumRemaining;
        $totals['production_pct'] = $sumOpening > 0 ? round(($sumEggs / $sumOpening) * 100, 1) : 0.0;
        $totals['feed_bags'] = round($sumFeedBags, 2);
        $totals['feed_kg'] = round($sumFeedKg, 1);
        $totals['feed_balance_bags'] = round(array_sum($farmFeedBalanceBags), 1);

        return $totals;
    }

    /**
     * @param  list<array{
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     opening_birds: int,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     feed_bags: float,
     *     feed_kg: float,
     *     production_pct: float
     * }>  $rows
     * @param  array{
     *     per_crate: int,
     *     pens: Collection<int, Pen>,
     *     farm_feed_balance_bags: array<int, float>
     * }  $data
     * @return array{
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     crates_whole: int,
     *     loose_eggs: int,
     *     crates_decimal: float,
     *     avg_production_pct: float,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     current_remaining_birds: int,
     *     feed_bags: float,
     *     feed_kg: float,
     *     feed_balance_bags: float
     * }
     */
    private function summarizeRangeRows(array $rows, array $data): array
    {
        $perCrate = $data['per_crate'];
        $totalEggs = 0;
        $freshEggs = 0;
        $crackedEggs = 0;
        $naturalDead = 0;
        $culled = 0;
        $mortalityCount = 0;
        $feedBags = 0.0;
        $feedKg = 0.0;
        $pctSum = 0.0;
        $pctCount = 0;

        foreach ($rows as $row) {
            $totalEggs += $row['total_eggs'];
            $freshEggs += $row['fresh_eggs'];
            $crackedEggs += $row['cracked_eggs'];
            $naturalDead += $row['natural_dead'];
            $culled += $row['culled'];
            $mortalityCount += $row['mortality_count'];
            $feedBags += $row['feed_bags'];
            $feedKg += $row['feed_kg'];

            if ($row['opening_birds'] > 0 && $row['total_eggs'] > 0) {
                $pctSum += $row['production_pct'];
                $pctCount++;
            }
        }

        $currentLiveBirds = 0;
        foreach ($data['pens'] as $pen) {
            if ($pen->status === PenStatus::Active) {
                $currentLiveBirds += (int) $pen->current_population;
            }
        }

        return [
            'total_eggs' => $totalEggs,
            'fresh_eggs' => $freshEggs,
            'cracked_eggs' => $crackedEggs,
            'crates_whole' => intdiv($totalEggs, $perCrate),
            'loose_eggs' => $totalEggs % $perCrate,
            'crates_decimal' => round($totalEggs / $perCrate, 1),
            'avg_production_pct' => $pctCount > 0 ? round($pctSum / $pctCount, 1) : 0.0,
            'natural_dead' => $naturalDead,
            'culled' => $culled,
            'mortality_count' => $mortalityCount,
            'current_remaining_birds' => $currentLiveBirds,
            'feed_bags' => round($feedBags, 2),
            'feed_kg' => round($feedKg, 1),
            'feed_balance_bags' => round(array_sum($data['farm_feed_balance_bags']), 1),
        ];
    }

    /**
     * @return array{
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     crates_whole: int,
     *     loose_eggs: int,
     *     crates_decimal: float,
     *     opening_birds: int,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     remaining_birds: int,
     *     production_pct: float,
     *     feed_bags: float,
     *     feed_kg: float,
     *     feed_balance_bags: float
     * }
     */
    private function emptyTotals(): array
    {
        return [
            'total_eggs' => 0,
            'fresh_eggs' => 0,
            'cracked_eggs' => 0,
            'crates_whole' => 0,
            'loose_eggs' => 0,
            'crates_decimal' => 0.0,
            'opening_birds' => 0,
            'natural_dead' => 0,
            'culled' => 0,
            'mortality_count' => 0,
            'remaining_birds' => 0,
            'production_pct' => 0.0,
            'feed_bags' => 0.0,
            'feed_kg' => 0.0,
            'feed_balance_bags' => 0.0,
        ];
    }

    /**
     * @return array{
     *     total_eggs: int,
     *     fresh_eggs: int,
     *     cracked_eggs: int,
     *     crates_whole: int,
     *     loose_eggs: int,
     *     crates_decimal: float,
     *     avg_production_pct: float,
     *     natural_dead: int,
     *     culled: int,
     *     mortality_count: int,
     *     current_remaining_birds: int,
     *     feed_bags: float,
     *     feed_kg: float,
     *     feed_balance_bags: float
     * }
     */
    private function emptyRangeTotals(): array
    {
        return [
            'total_eggs' => 0,
            'fresh_eggs' => 0,
            'cracked_eggs' => 0,
            'crates_whole' => 0,
            'loose_eggs' => 0,
            'crates_decimal' => 0.0,
            'avg_production_pct' => 0.0,
            'natural_dead' => 0,
            'culled' => 0,
            'mortality_count' => 0,
            'current_remaining_birds' => 0,
            'feed_bags' => 0.0,
            'feed_kg' => 0.0,
            'feed_balance_bags' => 0.0,
        ];
    }
}
