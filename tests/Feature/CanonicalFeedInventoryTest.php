<?php

use App\Enums\ApprovalStatus;
use App\Enums\InventoryCategory;
use App\Enums\InventoryTransactionType;
use App\Enums\UserRole;
use App\Models\ApprovalRequest;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('feed transactions convert bags to canonical kg and prevent negative stock', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $officer = User::factory()->create();
    $officer->assignRole(UserRole::InventoryOfficer->value);
    $officer->farms()->attach($farm->id, ['is_primary' => true]);

    $feed = InventoryItem::query()->create([
        'farm_id' => $farm->id,
        'sku' => 'FEED-25',
        'name' => 'Layer Mash',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 0,
        'reorder_level' => 100,
        'unit_cost' => 600,
    ]);

    // Receive 10 bags of 25kg = 250kg
    $this->actingAs($officer)
        ->post(route('inventory.transactions.store'), [
            'inventory_item_id' => $feed->id,
            'type' => InventoryTransactionType::Receipt->value,
            'input_quantity' => 10,
            'input_unit' => 'bag_25kg',
            'transaction_date' => now()->toDateString(),
        ])
        ->assertRedirect();

    expect((float) $feed->fresh()->current_stock)->toBe(250.0);

    // Issue 2 bags of 50kg = 100kg -> 150kg left
    $this->actingAs($officer)
        ->post(route('inventory.transactions.store'), [
            'inventory_item_id' => $feed->id,
            'type' => InventoryTransactionType::Issue->value,
            'input_quantity' => 2,
            'input_unit' => 'bag_50kg',
            'transaction_date' => now()->toDateString(),
        ])
        ->assertRedirect();

    expect((float) $feed->fresh()->current_stock)->toBe(150.0);

    // Cannot issue 200kg when only 150kg remains
    $this->actingAs($officer)
        ->post(route('inventory.transactions.store'), [
            'inventory_item_id' => $feed->id,
            'type' => InventoryTransactionType::Issue->value,
            'input_quantity' => 200,
            'input_unit' => 'kg',
            'transaction_date' => now()->toDateString(),
        ])
        ->assertSessionHasErrors('input_quantity');

    // Officer without inventory.adjust submitting adjustment queues an ApprovalRequest
    $this->actingAs($officer)
        ->post(route('inventory.transactions.store'), [
            'inventory_item_id' => $feed->id,
            'type' => InventoryTransactionType::Adjustment->value,
            'input_quantity' => -10,
            'input_unit' => 'kg',
            'transaction_date' => now()->toDateString(),
            'reason' => 'Physical store recount',
        ])
        ->assertSessionHas('warning');

    expect(ApprovalRequest::query()
        ->where('action_type', 'inventory_adjustment')
        ->where('status', ApprovalStatus::Pending->value)
        ->exists())->toBeTrue();
});
