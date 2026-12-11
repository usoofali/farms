<?php

use App\Enums\BatchStage;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\Pen;
use App\Models\PoultryBatch;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('authorised user can register a poultry batch with initial allocation and age calculation', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $supplier = Supplier::factory()->create(['name' => 'Zaria Hatcheries']);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $hatchDate = now()->subWeeks(2)->toDateString();

    $this->actingAs($manager)
        ->post(route('batches.store'), [
            'origin_farm_id' => $farm->id,
            'supplier_id' => $supplier->id,
            'breed' => 'ISA Brown',
            'hatch_date' => $hatchDate,
            'arrival_date' => $hatchDate,
            'ordered_quantity' => 2850,
            'initial_quantity' => 2800,
            'unit_cost' => 1100,
            'quantity_variance_reason' => '50 chicks short on delivery',
            'brooding_start_date' => $hatchDate,
        ])
        ->assertRedirect();

    $batch = PoultryBatch::query()->firstOrFail();

    expect($batch->batch_code)->toStartWith('AIF-GUS-')
        ->and($batch->origin_farm_id)->toBe($farm->id)
        ->and($batch->current_population)->toBe(2800)
        ->and($batch->ageInWeeks())->toBe(2)
        ->and($batch->stage)->toBe(BatchStage::Brooding)
        ->and((float) $batch->total_cost)->toBe(3080000.0);

    $allocation = FlockAllocation::query()->where('poultry_batch_id', $batch->id)->firstOrFail();
    expect($allocation->current_population)->toBe(2800)
        ->and($allocation->pen_id)->toBeNull();
});

test('registering a batch directly into a pen enforces pen capacity', function (): void {
    $farm = Farm::factory()->create(['code' => 'ANK']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 1000, 'current_population' => 0]);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $this->actingAs($manager)
        ->post(route('batches.store'), [
            'origin_farm_id' => $farm->id,
            'pen_id' => $pen->id,
            'hatch_date' => now()->toDateString(),
            'arrival_date' => now()->toDateString(),
            'initial_quantity' => 1200,
        ])
        ->assertSessionHasErrors('pen_id');

    expect(PoultryBatch::query()->count())->toBe(0);
});
