<?php

use App\Enums\InventoryCategory;
use App\Enums\InventoryTransferStatus;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('inter-farm stock transfer tracks dispatch and partial receipt with discrepancy notes', function (): void {
    $gusau = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $anka = Farm::factory()->create(['code' => 'ANK', 'name' => 'Anka Farm']);

    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $gusauItem = InventoryItem::query()->create([
        'farm_id' => $gusau->id,
        'sku' => 'GROWER-MASH',
        'name' => 'Grower Mash',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 1000,
        'reorder_level' => 100,
        'unit_cost' => 550,
    ]);

    // Dispatch 10 bags of 25kg (250kg) from Gusau to Anka
    $this->actingAs($admin)
        ->post(route('inventory.transfers.dispatch'), [
            'from_farm_id' => $gusau->id,
            'to_farm_id' => $anka->id,
            'transfer_date' => now()->toDateString(),
            'items' => [
                ['inventory_item_id' => $gusauItem->id, 'quantity' => 10, 'unit' => 'bag_25kg'],
            ],
        ])
        ->assertSessionHas('success');

    $transfer = InventoryTransfer::query()->with('items')->firstOrFail();

    expect((float) $gusauItem->fresh()->current_stock)->toBe(750.0)
        ->and($transfer->status)->toBe(InventoryTransferStatus::Dispatched);

    $line = $transfer->items->firstOrFail();

    // Receive 240kg at Anka (10kg lost in transit)
    $this->actingAs($admin)
        ->post(route('inventory.transfers.receive', $transfer), [
            'received_date' => now()->toDateString(),
            'items' => [
                [
                    'id' => $line->id,
                    'quantity_received_base' => 240,
                    'discrepancy_reason' => '10kg spilled from torn bag',
                ],
            ],
        ])
        ->assertSessionHas('success');

    $ankaItem = InventoryItem::query()
        ->where('farm_id', $anka->id)
        ->where('sku', 'GROWER-MASH')
        ->firstOrFail();

    expect($transfer->fresh()->status)->toBe(InventoryTransferStatus::PartiallyReceived)
        ->and((float) $ankaItem->current_stock)->toBe(240.0);
});
