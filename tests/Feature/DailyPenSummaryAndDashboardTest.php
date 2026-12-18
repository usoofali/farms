<?php

use App\Actions\Flock\RecordMortalityAction;
use App\Actions\Flock\RegisterBatchAction;
use App\Actions\Operations\SubmitDailyPenLogAction;
use App\Enums\InventoryCategory;
use App\Enums\MortalityType;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\EggGrade;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\InventoryItem;
use App\Models\Pen;
use App\Models\User;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed([
        RoleAndPermissionSeeder::class,
        EggGradeSeeder::class,
        ExpenseCategorySeeder::class,
    ]);
});

test('dashboard and reports summarize daily pen records farm mortality and daily and weekly expenses across all and single farm scopes', function (): void {
    $gusau = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $anka = Farm::factory()->create(['code' => 'ANK', 'name' => 'Anka Farm']);

    $gusauPen = Pen::factory()->create([
        'farm_id' => $gusau->id,
        'code' => 'G-P1',
        'name' => 'Gusau Layer Pen 1',
        'capacity' => 2500,
    ]);
    $ankaPen = Pen::factory()->create([
        'farm_id' => $anka->id,
        'code' => 'A-P1',
        'name' => 'Anka Layer Pen 1',
        'capacity' => 2500,
    ]);

    $owner = User::factory()->create();
    $owner->assignRole(UserRole::SystemAdmin->value);

    $gusauBatch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $gusau->id,
        'pen_id' => $gusauPen->id,
        'hatch_date' => now()->subWeeks(28)->toDateString(),
        'arrival_date' => now()->subWeeks(28)->toDateString(),
        'initial_quantity' => 1000,
    ], $owner);

    $ankaBatch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $anka->id,
        'pen_id' => $ankaPen->id,
        'hatch_date' => now()->subWeeks(26)->toDateString(),
        'arrival_date' => now()->subWeeks(26)->toDateString(),
        'initial_quantity' => 500,
    ], $owner);

    $gusauFeed = InventoryItem::query()->create([
        'farm_id' => $gusau->id,
        'sku' => 'GUS-LAYER',
        'name' => 'Layer Mash 25kg',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 250, // 10 bags initially
        'reorder_level' => 50,
        'unit_cost' => 600,
    ]);

    $freshGrade = EggGrade::query()->where('code', 'FRESH')->firstOrFail();
    $today = now()->toDateString();

    // Gusau Daily Pen Log today: 25 crates + 10 loose = 760 eggs (76.0% of 1000), 4 bags feed (leaves 6.0 bags), 2 dead (998 left), Multivitamin
    app(SubmitDailyPenLogAction::class)->execute([
        'pen_id' => $gusauPen->id,
        'log_date' => $today,
        'eggs' => [
            ['egg_grade_id' => $freshGrade->id, 'crates' => 25, 'loose_eggs' => 10],
        ],
        'mortality_quantity' => 2,
        'mortality_type' => MortalityType::Mortality->value,
        'mortality_reason' => 'Heat stress',
        'feed_item_id' => $gusauFeed->id,
        'feed_quantity' => 4,
        'feed_unit' => 'bag_25kg',
        'medication_name' => 'Multivitamin',
        'medication_dosage' => '200g in water',
    ], $owner);

    // Anka culling today: 3 birds removed (leaves 497)
    $ankaAlloc = FlockAllocation::query()->where('poultry_batch_id', $ankaBatch->id)->firstOrFail();
    app(RecordMortalityAction::class)->execute([
        'flock_allocation_id' => $ankaAlloc->id,
        'record_date' => $today,
        'type' => MortalityType::Culling->value,
        'quantity' => 3,
        'reason' => 'Weak birds',
    ], $owner);

    $expenseCategory = ExpenseCategory::query()->where('code', 'POWER')->firstOrFail();
    $otherDayThisWeek = now()->isSameDay(now()->startOfWeek())
        ? now()->startOfWeek()->addDay()->toDateString()
        : now()->startOfWeek()->toDateString();
    $lastWeekDate = now()->startOfWeek()->subDays(2)->toDateString();

    Expense::query()->create([
        'reference' => 'EXP-TEST-001',
        'farm_id' => $gusau->id,
        'expense_category_id' => $expenseCategory->id,
        'expense_date' => $today,
        'description' => 'Generator diesel',
        'amount' => 15000,
        'payment_method' => PaymentMethod::Cash,
        'recorded_by' => $owner->id,
    ]);

    Expense::query()->create([
        'reference' => 'EXP-TEST-002',
        'farm_id' => $anka->id,
        'expense_category_id' => $expenseCategory->id,
        'expense_date' => $otherDayThisWeek,
        'description' => 'Anka fuel',
        'amount' => 10000,
        'payment_method' => PaymentMethod::Cash,
        'recorded_by' => $owner->id,
    ]);

    Expense::query()->create([
        'reference' => 'EXP-TEST-003',
        'farm_id' => $gusau->id,
        'expense_category_id' => $expenseCategory->id,
        'expense_date' => $lastWeekDate,
        'description' => 'Last week diesel',
        'amount' => 25000,
        'payment_method' => PaymentMethod::BankTransfer,
        'recorded_by' => $owner->id,
    ]);

    // 1. All Farms Dashboard view
    $allFarmsResponse = $this->actingAs($owner)
        ->get(route('dashboard', ['date' => $today]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('summaryPeriod', 'daily')
            ->where('summaryDate', $today)
            ->has('dailyPenSummary.rows', 2)
            ->where('dailyPenSummary.totals.total_eggs', 760)
            ->where('dailyPenSummary.totals.opening_birds', 1500)
            ->where('dailyPenSummary.totals.mortality_count', 5)
            ->where('dailyPenSummary.totals.remaining_birds', 1495)
            ->where('dailyPenSummary.totals.feed_bags', 4)
            ->where('dailyPenSummary.totals.feed_balance_bags', 6)
            ->where('todayPenTotals.feed_bags', 4)
            ->where('todayPenTotals.feed_balance_bags', 6)
            ->where('mortalitySummary.selected_date.dead', 2)
            ->where('mortalitySummary.selected_date.culled', 3)
            ->where('mortalitySummary.selected_date.total', 5)
            ->where('mortalitySummary.all_time.total', 5)
            ->has('mortalitySummary.by_farm', 2)
            ->where('expenseSummary.selected_date_total', 15000)
            ->where('expenseSummary.this_week_total', 25000)
            ->has('expenseSummary.daily_breakdown', 7)
            ->has('expenseSummary.weekly_breakdown', 6));

    /** @var list<array<string, mixed>> $penRows */
    $penRows = $allFarmsResponse->inertiaProps('dailyPenSummary.rows');
    $gusauRow = collect($penRows)->firstWhere('pen_id', $gusauPen->id);

    expect($gusauRow)->not->toBeNull()
        ->and($gusauRow)->not->toHaveKey('feed_balance_bags')
        ->and($gusauRow['age_weeks'])->toBe(28)
        ->and($gusauRow['age_label'])->toBe('Week 28')
        ->and($gusauRow['crates_whole'])->toBe(25)
        ->and($gusauRow['loose_eggs'])->toBe(10)
        ->and($gusauRow['opening_birds'])->toBe(1000)
        ->and($gusauRow['mortality_count'])->toBe(2)
        ->and($gusauRow['remaining_birds'])->toBe(998)
        ->and((float) $gusauRow['production_pct'])->toBe(76.0)
        ->and((float) $gusauRow['feed_bags'])->toBe(4.0)
        ->and($gusauRow['drugs'])->toBe('Multivitamin (200g in water)');

    $ankaRow = collect($penRows)->firstWhere('pen_id', $ankaPen->id);
    expect($ankaRow)->not->toBeNull()
        ->and($ankaRow['age_weeks'])->toBe(26)
        ->and($ankaRow['age_label'])->toBe('Week 26');

    // 1b. Weekly and Monthly dashboard tabs
    $this->actingAs($owner)
        ->withSession(['active_farm_id' => $gusau->id])
        ->get(route('dashboard', ['period' => 'weekly', 'date' => $today]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('summaryPeriod', 'weekly')
            ->where('dailyPenSummary.period', 'weekly')
            ->has('dailyPenSummary.rows', 1)
            ->where('dailyPenSummary.rows.0.age_label', 'Week 28')
            ->where('dailyPenSummary.totals.total_eggs', 760)
            ->where('dailyPenSummary.totals.feed_bags', 4)
            ->where('todayPenTotals.feed_balance_bags', 6));

    $this->actingAs($owner)
        ->withSession(['active_farm_id' => $gusau->id])
        ->get(route('dashboard', ['period' => 'monthly', 'month' => now()->format('Y-m')]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('summaryPeriod', 'monthly')
            ->where('dailyPenSummary.period', 'monthly')
            ->has('dailyPenSummary.rows', 1)
            ->where('dailyPenSummary.rows.0.age_label', 'Week 28')
            ->where('dailyPenSummary.totals.total_eggs', 760)
            ->where('dailyPenSummary.totals.feed_bags', 4));

    // 2. Single-farm active_farm_id scoping (Gusau only)
    $this->actingAs($owner)
        ->withSession(['active_farm_id' => $gusau->id])
        ->get(route('dashboard', ['date' => $today]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->has('dailyPenSummary.rows', 1)
            ->where('dailyPenSummary.totals.opening_birds', 1000)
            ->where('dailyPenSummary.totals.mortality_count', 2)
            ->where('mortalitySummary.selected_date.total', 2)
            ->where('mortalitySummary.selected_date.dead', 2)
            ->where('mortalitySummary.selected_date.culled', 0)
            ->has('mortalitySummary.by_farm', 0)
            ->where('expenseSummary.selected_date_total', 15000)
            ->where('expenseSummary.this_week_total', 15000));

    // 3. Reports UI + CSV + PDF export for daily/weekly/monthly pen summaries
    $this->actingAs($owner)
        ->get(route('reports.index', [
            'type' => 'daily_pen_summary',
            'from' => $today,
            'to' => $today,
            'farm_id' => $gusau->id,
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reports/Index')
            ->where('report.type', 'daily_pen_summary')
            ->has('report.columns', 11)
            ->where('report.columns.2', 'Age')
            ->has('report.rows', 1)
            ->where('report.rows.0.1', 'Gusau Layer Pen 1')
            ->where('report.rows.0.2', 'Week 28')
            ->where('report.rows.0.5', '76.0%')
            ->where('report.rows.0.10', 'Multivitamin (200g in water)'));

    foreach (['weekly_pen_summary', 'monthly_pen_summary'] as $groupedType) {
        $this->actingAs($owner)
            ->get(route('reports.index', [
                'type' => $groupedType,
                'from' => now()->startOfMonth()->toDateString(),
                'to' => now()->endOfMonth()->toDateString(),
                'farm_id' => $gusau->id,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('reports/Index')
                ->where('report.type', $groupedType)
                ->has('report.columns', 11)
                ->where('report.columns.2', 'Age')
                ->has('report.rows', 1)
                ->where('report.rows.0.1', 'Gusau Layer Pen 1')
                ->where('report.rows.0.2', 'Week 28'));
    }

    $csv = $this->actingAs($owner)->get(route('reports.export.csv', [
        'type' => 'weekly_pen_summary',
        'from' => now()->startOfWeek()->toDateString(),
        'to' => now()->endOfWeek()->toDateString(),
    ]));
    $csv->assertOk();
    expect($csv->headers->get('content-type'))->toContain('text/csv');

    $pdf = $this->actingAs($owner)->get(route('reports.export.pdf', [
        'type' => 'monthly_pen_summary',
        'from' => now()->startOfMonth()->toDateString(),
        'to' => now()->endOfMonth()->toDateString(),
    ]));
    $pdf->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');

    expect($gusauBatch->fresh()->current_population)->toBe(998);
});
