<?php

use App\Enums\InventoryCategory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SupplierCategory;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\InventoryItem;
use App\Models\Procurement;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class]);
});

test('procurement auto-receives linked inventory in canonical kg and tracks installment payments', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $supplier = Supplier::query()->create([
        'name' => 'Zaria Feed Mill',
        'category' => SupplierCategory::Feed,
        'phone' => '08030001111',
        'is_active' => true,
    ]);

    $feed = InventoryItem::query()->create([
        'farm_id' => $farm->id,
        'sku' => 'LAY-MASH-25',
        'name' => 'Layer Mash 25kg',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 100,
        'reorder_level' => 50,
        'unit_cost' => 14000,
    ]);

    // Purchase 10 bags @ 15,000 = 150,000 with 50,000 deposit paid
    $this->actingAs($manager)
        ->post(route('procurements.store'), [
            'farm_id' => $farm->id,
            'supplier_id' => $supplier->id,
            'purchase_date' => now()->toDateString(),
            'invoice_number' => 'MILL-201',
            'amount_paid' => 50000,
            'payment_method' => PaymentMethod::BankTransfer->value,
            'items' => [
                [
                    'inventory_item_id' => $feed->id,
                    'description' => 'Layer Mash 25kg',
                    'input_quantity' => 10,
                    'input_unit' => 'bag_25kg',
                    'unit_cost' => 15000,
                ],
            ],
        ])
        ->assertRedirect();

    $procurement = Procurement::query()->firstOrFail();

    // 100kg opening + (10 * 25kg) = 350kg
    expect((float) $feed->fresh()->current_stock)->toBe(350.0)
        ->and((float) $procurement->total_amount)->toBe(150000.0)
        ->and((float) $procurement->balance_due)->toBe(100000.0)
        ->and($procurement->payment_status)->toBe(PaymentStatus::Partial);

    // Follow-up payment for remaining 100,000
    $this->actingAs($manager)
        ->post(route('procurements.payments.store', $procurement), [
            'payment_date' => now()->toDateString(),
            'amount' => 100000,
            'method' => PaymentMethod::BankTransfer->value,
            'reference' => 'ZEN-9091',
        ])
        ->assertRedirect();

    expect($procurement->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and((float) $procurement->fresh()->balance_due)->toBe(0.0);
});
