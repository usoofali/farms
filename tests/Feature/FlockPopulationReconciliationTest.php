<?php

use App\Actions\Flock\RecordMortalityAction;
use App\Actions\Flock\RegisterBatchAction;
use App\Actions\Flock\TransferBatchAction;
use App\Enums\MortalityType;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\Pen;
use App\Models\User;
use App\Services\FlockPopulationService;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('batch and pen populations stay synchronized across split transfers and mortality and reconcile command fixes drift', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $pen1 = Pen::factory()->create(['farm_id' => $farm->id, 'code' => 'PEN-1', 'capacity' => 2800]);
    $pen2 = Pen::factory()->create(['farm_id' => $farm->id, 'code' => 'PEN-2', 'capacity' => 2800]);

    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'hatch_date' => now()->subWeeks(6)->toDateString(),
        'arrival_date' => now()->subWeeks(6)->toDateString(),
        'initial_quantity' => 2800,
    ], $admin);

    $initialAlloc = $batch->activeAllocations()->firstOrFail();

    app(TransferBatchAction::class)->execute($batch, [
        'from_allocation_id' => $initialAlloc->id,
        'to_pen_id' => $pen1->id,
        'transfer_date' => now()->toDateString(),
        'quantity' => 1500,
    ], $admin);

    app(TransferBatchAction::class)->execute($batch, [
        'from_allocation_id' => $initialAlloc->id,
        'to_pen_id' => $pen2->id,
        'transfer_date' => now()->toDateString(),
        'quantity' => 1300,
    ], $admin);

    $pen1Alloc = $batch->activeAllocations()->where('pen_id', $pen1->id)->firstOrFail();

    app(RecordMortalityAction::class)->execute([
        'flock_allocation_id' => $pen1Alloc->id,
        'record_date' => now()->toDateString(),
        'type' => MortalityType::Mortality->value,
        'quantity' => 15,
    ], $admin);

    expect($batch->fresh()->current_population)->toBe(2785)
        ->and($pen1->fresh()->current_population)->toBe(1485)
        ->and($pen2->fresh()->current_population)->toBe(1300);

    // Simulate manual DB projection drift and run reconciliation
    $batch->forceFill(['current_population' => 9999])->saveQuietly();
    $pen1->forceFill(['current_population' => 10])->saveQuietly();

    $result = app(FlockPopulationService::class)->reconcileAll();

    expect($result['batches_fixed'])->toBe(1)
        ->and($result['pens_fixed'])->toBe(1)
        ->and($batch->fresh()->current_population)->toBe(2785)
        ->and($pen1->fresh()->current_population)->toBe(1485);

    $this->artisan('farms:reconcile-populations')->assertSuccessful();
});
