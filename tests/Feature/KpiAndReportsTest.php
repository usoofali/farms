<?php

use App\Actions\Flock\RecordMortalityAction;
use App\Actions\Flock\RegisterBatchAction;
use App\Enums\InventoryCategory;
use App\Enums\InventoryTransactionType;
use App\Enums\MortalityType;
use App\Enums\UserRole;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Pen;
use App\Models\User;
use App\Services\KpiCalculationService;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, EggGradeSeeder::class]);
});

test('kpi service separates culling from natural deaths computes estimated vs measured fcr and reports export csv and pdf', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 2800]);
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'hatch_date' => now()->subWeeks(30)->toDateString(),
        'arrival_date' => now()->subWeeks(30)->toDateString(),
        'initial_quantity' => 1000,
    ], $manager);
    $allocation = FlockAllocation::query()->where('poultry_batch_id', $batch->id)->firstOrFail();

    app(RecordMortalityAction::class)->execute([
        'flock_allocation_id' => $allocation->id,
        'record_date' => now()->toDateString(),
        'type' => MortalityType::Mortality->value,
        'quantity' => 5,
        'reason' => 'Heat',
    ], $manager);

    app(RecordMortalityAction::class)->execute([
        'flock_allocation_id' => $allocation->id,
        'record_date' => now()->toDateString(),
        'type' => MortalityType::Culling->value,
        'quantity' => 15,
        'reason' => 'Non-layer culling',
    ], $manager);

    $large = EggGrade::query()->where('code', 'LARGE')->firstOrFail();
    EggProduction::query()->create([
        'farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'poultry_batch_id' => $batch->id,
        'flock_allocation_id' => $allocation->id,
        'egg_grade_id' => $large->id,
        'production_date' => now()->toDateString(),
        'quantity_eggs' => 750,
        'measured_egg_mass_kg' => 45.0,
        'recorded_by' => $manager->id,
    ]);

    $feed = InventoryItem::query()->create([
        'farm_id' => $farm->id,
        'sku' => 'LAYER-MASH',
        'name' => 'Layer Mash 25kg',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 450,
        'reorder_level' => 100,
        'unit_cost' => 600,
    ]);

    InventoryTransaction::query()->create([
        'farm_id' => $farm->id,
        'inventory_item_id' => $feed->id,
        'type' => InventoryTransactionType::Consumption,
        'input_quantity' => 90,
        'input_unit' => 'kg',
        'quantity_base' => -90,
        'balance_after' => 450,
        'unit_cost' => 600,
        'transaction_date' => now()->toDateString(),
        'poultry_batch_id' => $batch->id,
        'flock_allocation_id' => $allocation->id,
        'pen_id' => $pen->id,
        'recorded_by' => $manager->id,
    ]);

    $kpi = app(KpiCalculationService::class)->farmSummary([$farm->id], 30);

    expect($kpi['live_birds'])->toBe(980)
        ->and($kpi['natural_deaths'])->toBe(5)
        ->and($kpi['cullings'])->toBe(15)
        ->and($kpi['today_crates'])->toBe(25.0)
        ->and($kpi['fcr_value'])->toBe(2.0)
        ->and($kpi['fcr_basis'])->toBe('measured');

    // Reports UI + CSV + PDF exports
    $this->actingAs($manager)->get(route('reports.index'))->assertOk();

    $csv = $this->actingAs($manager)->get(route('reports.export.csv', ['type' => 'egg_production']));
    $csv->assertOk();
    expect($csv->headers->get('content-type'))->toContain('text/csv');

    $pdf = $this->actingAs($manager)->get(route('reports.export.pdf', ['type' => 'income_expenditure']));
    $pdf->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');

    // Farm worker without reports.view cannot view or export reports
    $worker = User::factory()->create();
    $worker->assignRole(UserRole::FarmWorker->value);
    $worker->farms()->attach($farm->id, ['is_primary' => true]);

    $this->actingAs($worker)->get(route('reports.index'))->assertForbidden();
});
