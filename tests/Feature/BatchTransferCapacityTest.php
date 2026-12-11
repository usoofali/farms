<?php

use App\Actions\Flock\RegisterBatchAction;
use App\Enums\ApprovalStatus;
use App\Enums\PermissionName;
use App\Enums\UserRole;
use App\Models\ApprovalRequest;
use App\Models\Farm;
use App\Models\Pen;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('transfer blocks over-capacity unless authorised override or approval request is submitted', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 500, 'current_population' => 0]);

    $transferRole = Role::create(['name' => 'junior-transfer-user', 'guard_name' => 'web']);
    $transferRole->syncPermissions([
        PermissionName::FarmsView->value,
        PermissionName::BatchesView->value,
        PermissionName::BatchesTransfer->value,
    ]);

    $worker = User::factory()->create();
    $worker->assignRole($transferRole);
    $worker->farms()->attach($farm->id, ['is_primary' => true]);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'hatch_date' => now()->subWeeks(5)->toDateString(),
        'arrival_date' => now()->subWeeks(5)->toDateString(),
        'initial_quantity' => 600,
    ], $manager);

    $sourceAlloc = $batch->activeAllocations()->firstOrFail();

    // Without override flag, validation fails
    $this->actingAs($manager)
        ->post(route('batches.transfer', $batch), [
            'from_allocation_id' => $sourceAlloc->id,
            'to_pen_id' => $pen->id,
            'transfer_date' => now()->toDateString(),
            'quantity' => 550,
        ])
        ->assertSessionHasErrors('quantity');

    // User without pens.override-capacity submits an approval request instead
    $this->actingAs($worker)
        ->post(route('batches.transfer', $batch), [
            'from_allocation_id' => $sourceAlloc->id,
            'to_pen_id' => $pen->id,
            'transfer_date' => now()->toDateString(),
            'quantity' => 550,
            'capacity_override' => true,
            'override_reason' => 'Temporary overflow before pen 2 completes',
        ])
        ->assertSessionHas('warning');

    expect(ApprovalRequest::query()
        ->where('action_type', 'pen_capacity_override')
        ->where('status', ApprovalStatus::Pending->value)
        ->exists())->toBeTrue();

    // Manager with pens.override-capacity executes directly with reason
    $this->actingAs($manager)
        ->post(route('batches.transfer', $batch), [
            'from_allocation_id' => $sourceAlloc->id,
            'to_pen_id' => $pen->id,
            'transfer_date' => now()->toDateString(),
            'quantity' => 550,
            'capacity_override' => true,
            'override_reason' => 'Approved temporary overcrowding',
        ])
        ->assertSessionHas('success');

    expect($pen->fresh()->current_population)->toBe(550);
});

test('inter-farm transfer preserves origin farm and grants destination farm access to the batch', function (): void {
    $gusau = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $anka = Farm::factory()->create(['code' => 'ANK', 'name' => 'Anka Farm']);
    $ankaPen = Pen::factory()->create(['farm_id' => $anka->id, 'capacity' => 2800]);

    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $ankaManager = User::factory()->create();
    $ankaManager->assignRole(UserRole::FarmManager->value);
    $ankaManager->farms()->attach($anka->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $gusau->id,
        'hatch_date' => now()->subWeeks(8)->toDateString(),
        'arrival_date' => now()->subWeeks(8)->toDateString(),
        'initial_quantity' => 1000,
    ], $admin);

    // Before transfer, Anka manager cannot see Gusau-only batch
    $this->actingAs($ankaManager)
        ->get(route('batches.show', $batch))
        ->assertForbidden();

    $sourceAlloc = $batch->activeAllocations()->firstOrFail();

    $this->actingAs($admin)
        ->post(route('batches.transfer', $batch), [
            'from_allocation_id' => $sourceAlloc->id,
            'to_pen_id' => $ankaPen->id,
            'transfer_date' => now()->toDateString(),
            'quantity' => 1000,
        ])
        ->assertSessionHas('success');

    expect($batch->fresh()->origin_farm_id)->toBe($gusau->id)
        ->and($ankaPen->fresh()->current_population)->toBe(1000);

    // After transfer to Anka, Anka manager can now view batch traceability
    $this->actingAs($ankaManager)
        ->get(route('batches.show', $batch))
        ->assertOk();
});
