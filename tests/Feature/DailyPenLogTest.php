<?php

use App\Actions\Flock\RegisterBatchAction;
use App\Actions\Flock\TransferBatchAction;
use App\Enums\EggStockMovementType;
use App\Enums\InventoryCategory;
use App\Enums\UserRole;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\HealthRecord;
use App\Models\InventoryItem;
use App\Models\Pen;
use App\Models\User;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, EggGradeSeeder::class]);
});

test('daily pen log auto-selects single batch records multi-grade eggs mortality feed in kg and optional drugs atomically', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 2800]);
    $worker = User::factory()->create();
    $worker->assignRole(UserRole::FarmWorker->value);
    $worker->farms()->attach($farm->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'hatch_date' => now()->subWeeks(24)->toDateString(),
        'arrival_date' => now()->subWeeks(24)->toDateString(),
        'initial_quantity' => 1000,
    ], $worker);

    $feed = InventoryItem::query()->create([
        'farm_id' => $farm->id,
        'sku' => 'LAYER-MASH',
        'name' => 'Layer Mash 25kg',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 500,
        'reorder_level' => 100,
        'unit_cost' => 600,
    ]);

    $freshGrade = EggGrade::query()->where('code', 'FRESH')->firstOrFail();
    $crackedGrade = EggGrade::query()->where('code', 'CRACKED')->firstOrFail();
    $uuid = Str::uuid()->toString();

    $this->actingAs($worker)
        ->post(route('daily-log.store'), [
            'daily_log_uuid' => $uuid,
            'pen_id' => $pen->id,
            'log_date' => now()->toDateString(),
            'eggs' => [
                ['egg_grade_id' => $freshGrade->id, 'crates' => 20, 'loose_eggs' => 5],
                ['egg_grade_id' => $crackedGrade->id, 'crates' => 0, 'loose_eggs' => 12],
            ],
            'mortality_quantity' => 3,
            'mortality_type' => 'mortality',
            'mortality_reason' => 'Heat',
            'feed_item_id' => $feed->id,
            'feed_quantity' => 4,
            'feed_unit' => 'bag_25kg',
            'medication_name' => 'Multivitamin',
            'medication_dosage' => '100g in water',
            'medication_cost' => 2500,
        ])
        ->assertRedirect(route('daily-log.create'));

    expect(EggProduction::query()->where('egg_grade_id', $freshGrade->id)->value('quantity_eggs'))->toBe(605)
        ->and(EggProduction::query()->where('egg_grade_id', $crackedGrade->id)->value('quantity_eggs'))->toBe(12)
        ->and(EggStockMovement::query()->where('egg_grade_id', $freshGrade->id)->where('type', EggStockMovementType::ProductionIn->value)->value('balance_after_eggs'))->toBe(605)
        ->and($batch->fresh()->current_population)->toBe(997)
        ->and((float) $feed->fresh()->current_stock)->toBe(400.0)
        ->and(HealthRecord::query()->where('daily_log_uuid', $uuid)->count())->toBe(1);

    // Duplicate daily_log_uuid rejected cleanly
    $this->actingAs($worker)
        ->post(route('daily-log.store'), [
            'daily_log_uuid' => $uuid,
            'pen_id' => $pen->id,
            'log_date' => now()->toDateString(),
            'mortality_quantity' => 1,
        ])
        ->assertSessionHasErrors('daily_log_uuid');

    // Daily pen log form and aggregated Eggs & Store view render cleanly (SQLite + MySQL ONLY_FULL_GROUP_BY)
    $this->actingAs($worker)
        ->get(route('daily-log.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('operations/DailyPenLog')
            ->has('eggGrades', 2));

    $this->actingAs($worker)
        ->get(route('eggs.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('eggs/Index')
            ->where('stockSummary.fresh_eggs', 605)
            ->where('stockSummary.cracked_eggs', 12)
            ->has('productions.data', 1)
            ->where('productions.data.0.fresh_eggs', 605)
            ->where('productions.data.0.cracked_eggs', 12)
            ->where('productions.data.0.total_eggs', 617));
});

test('mixed-batch pen requires explicit batch choice and supports proportional feed split', function (): void {
    $farm = Farm::factory()->create(['code' => 'ANK']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 2800]);
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $batchA = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'hatch_date' => now()->subWeeks(22)->toDateString(),
        'arrival_date' => now()->subWeeks(22)->toDateString(),
        'initial_quantity' => 1500,
    ], $manager);
    $batchB = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'hatch_date' => now()->subWeeks(20)->toDateString(),
        'arrival_date' => now()->subWeeks(20)->toDateString(),
        'initial_quantity' => 500,
    ], $manager);

    app(TransferBatchAction::class)->execute($batchA, [
        'from_allocation_id' => $batchA->activeAllocations()->firstOrFail()->id,
        'to_pen_id' => $pen->id,
        'transfer_date' => now()->toDateString(),
        'quantity' => 1500,
    ], $manager);
    app(TransferBatchAction::class)->execute($batchB, [
        'from_allocation_id' => $batchB->activeAllocations()->firstOrFail()->id,
        'to_pen_id' => $pen->id,
        'transfer_date' => now()->toDateString(),
        'quantity' => 500,
    ], $manager);

    $feed = InventoryItem::query()->create([
        'farm_id' => $farm->id,
        'sku' => 'LAYER-MASH',
        'name' => 'Layer Mash',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 1000,
        'reorder_level' => 100,
        'unit_cost' => 600,
    ]);

    $fresh = EggGrade::query()->where('code', 'FRESH')->firstOrFail();

    // Missing flock_allocation_id in mixed pen fails validation
    $this->actingAs($manager)
        ->post(route('daily-log.store'), [
            'pen_id' => $pen->id,
            'log_date' => now()->toDateString(),
            'eggs' => [['egg_grade_id' => $fresh->id, 'crates' => 5, 'loose_eggs' => 0]],
        ])
        ->assertSessionHasErrors('flock_allocation_id');

    $allocA = $batchA->activeAllocations()->where('pen_id', $pen->id)->firstOrFail();

    // Proportional feed split: 4 bags * 25kg = 100kg -> 75kg to Batch A (1500/2000), 25kg to Batch B (500/2000)
    $this->actingAs($manager)
        ->post(route('daily-log.store'), [
            'pen_id' => $pen->id,
            'flock_allocation_id' => $allocA->id,
            'log_date' => now()->toDateString(),
            'eggs' => [['egg_grade_id' => $fresh->id, 'crates' => 5, 'loose_eggs' => 0]],
            'feed_item_id' => $feed->id,
            'feed_quantity' => 4,
            'feed_unit' => 'bag_25kg',
            'split_feed_across_pen' => true,
        ])
        ->assertRedirect(route('daily-log.create'));

    expect((float) $feed->fresh()->current_stock)->toBe(900.0)
        ->and((float) $feed->transactions()->where('poultry_batch_id', $batchA->id)->value('quantity_base'))->toBe(-75.0)
        ->and((float) $feed->transactions()->where('poultry_batch_id', $batchB->id)->value('quantity_base'))->toBe(-25.0);
});
