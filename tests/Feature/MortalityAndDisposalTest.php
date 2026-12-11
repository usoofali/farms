<?php

use App\Actions\Flock\RegisterBatchAction;
use App\Enums\BatchStage;
use App\Enums\DisposalMethod;
use App\Enums\MortalityType;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Farm;
use App\Models\MortalityRecord;
use App\Models\Pen;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('mortality and culling are recorded separately and cannot exceed available allocation birds', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 1000]);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'hatch_date' => now()->subWeeks(25)->toDateString(),
        'arrival_date' => now()->subWeeks(25)->toDateString(),
        'initial_quantity' => 100,
    ], $manager);

    $alloc = $batch->activeAllocations()->firstOrFail();

    $this->actingAs($manager)
        ->post(route('mortality.store'), [
            'flock_allocation_id' => $alloc->id,
            'record_date' => now()->toDateString(),
            'type' => MortalityType::Mortality->value,
            'quantity' => 4,
            'reason' => 'Heat stress',
        ])
        ->assertRedirect();

    $this->actingAs($manager)
        ->post(route('mortality.store'), [
            'flock_allocation_id' => $alloc->id,
            'record_date' => now()->toDateString(),
            'type' => MortalityType::Culling->value,
            'quantity' => 6,
            'reason' => 'Non-laying culls',
        ])
        ->assertRedirect();

    $this->actingAs($manager)
        ->post(route('mortality.store'), [
            'flock_allocation_id' => $alloc->id,
            'record_date' => now()->toDateString(),
            'type' => MortalityType::Mortality->value,
            'quantity' => 95,
        ])
        ->assertSessionHasErrors('quantity');

    expect($batch->fresh()->current_population)->toBe(90)
        ->and($pen->fresh()->current_population)->toBe(90)
        ->and(MortalityRecord::query()->where('type', MortalityType::Mortality->value)->sum('quantity'))->toBe(4)
        ->and(MortalityRecord::query()->where('type', MortalityType::Culling->value)->sum('quantity'))->toBe(6);
});

test('spent layer disposal reduces population and marks batch disposed when zero birds remain', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 500]);
    $customer = Customer::factory()->create();

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'hatch_date' => now()->subWeeks(85)->toDateString(),
        'arrival_date' => now()->subWeeks(85)->toDateString(),
        'initial_quantity' => 200,
        'stage' => BatchStage::Laying->value,
    ], $manager);

    $alloc = $batch->activeAllocations()->firstOrFail();

    $this->actingAs($manager)
        ->post(route('batches.dispose', $batch), [
            'flock_allocation_id' => $alloc->id,
            'disposal_date' => now()->toDateString(),
            'method' => DisposalMethod::SpentLayerSale->value,
            'quantity' => 200,
            'unit_price' => 3500,
            'customer_id' => $customer->id,
            'reason' => 'End of laying cycle',
        ])
        ->assertSessionHas('success');

    expect($batch->fresh()->current_population)->toBe(0)
        ->and($batch->fresh()->stage)->toBe(BatchStage::Disposed)
        ->and($pen->fresh()->current_population)->toBe(0);
});
