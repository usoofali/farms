<?php

use App\Actions\Flock\DisposeFlockAction;
use App\Actions\Flock\RegisterBatchAction;
use App\Enums\BatchStage;
use App\Enums\DisposalMethod;
use App\Enums\ProductionCycleStatus;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('production cycle cannot be closed while live birds remain and closes cleanly once empty', function (): void {
    $farm = Farm::factory()->create(['code' => 'ANK']);
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'hatch_date' => now()->subWeeks(90)->toDateString(),
        'arrival_date' => now()->subWeeks(90)->toDateString(),
        'initial_quantity' => 50,
    ], $manager);

    $cycle = $batch->cycles()->firstOrFail();
    $alloc = $batch->activeAllocations()->firstOrFail();

    $this->actingAs($manager)
        ->post(route('cycles.close', $cycle), [
            'closure_notes' => 'Premature close attempt',
        ])
        ->assertSessionHasErrors('cycle');

    expect($cycle->fresh()->status)->toBe(ProductionCycleStatus::Active);

    app(DisposeFlockAction::class)->execute([
        'flock_allocation_id' => $alloc->id,
        'disposal_date' => now()->toDateString(),
        'method' => DisposalMethod::SpentLayerSale->value,
        'quantity' => 50,
        'reason' => 'Final spent layer clearance',
    ], $manager);

    $this->actingAs($manager)
        ->post(route('cycles.close', $cycle), [
            'end_date' => now()->toDateString(),
            'closure_notes' => 'Pen cleaned and disinfected for next batch',
        ])
        ->assertSessionHas('success');

    expect($cycle->fresh()->status)->toBe(ProductionCycleStatus::Closed)
        ->and($cycle->fresh()->closed_by)->toBe($manager->id)
        ->and($batch->fresh()->stage)->toBe(BatchStage::Closed);
});
