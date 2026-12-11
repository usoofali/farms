<?php

use App\Enums\BookingScope;
use App\Enums\EggStockMovementType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PermissionName;
use App\Enums\SaleProductType;
use App\Enums\SaleReturnCondition;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\EggGrade;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, EggGradeSeeder::class]);
});

test('walk-in sales cannot sell crates reserved for bookings unless user overrides with reason', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $cashier = User::factory()->create();
    $cashier->givePermissionTo([
        PermissionName::BookingsView->value,
        PermissionName::BookingsCreate->value,
        PermissionName::SalesView->value,
        PermissionName::SalesCreate->value,
    ]);
    $cashier->farms()->attach($farm->id, ['is_primary' => true]);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $large = EggGrade::query()->where('code', 'LARGE')->firstOrFail();

    // 25 crates (750 eggs) in store
    EggStockMovement::query()->create([
        'farm_id' => $farm->id,
        'egg_grade_id' => $large->id,
        'movement_date' => now()->toDateString(),
        'type' => EggStockMovementType::ProductionIn,
        'quantity_eggs' => 750,
        'balance_after_eggs' => 750,
        'recorded_by' => $manager->id,
    ]);

    $bookingCustomer = Customer::factory()->create(['name' => 'Booked Buyer']);
    $walkInCustomer = Customer::factory()->create(['name' => 'Walk-In Buyer']);

    // Queue booking for 20 crates (leaves 5 free crates)
    $this->actingAs($manager)->post(route('bookings.store'), [
        'fulfillment_scope' => BookingScope::SingleFarm->value,
        'farm_id' => $farm->id,
        'customer_id' => $bookingCustomer->id,
        'egg_grade_id' => $large->id,
        'crates_ordered' => 20,
    ])->assertRedirect();

    // Cashier attempts to sell 10 crates -> touches reserved stock without override permission -> blocked
    $this->actingAs($cashier)
        ->post(route('sales.store'), [
            'farm_id' => $farm->id,
            'customer_id' => $walkInCustomer->id,
            'sale_date' => now()->toDateString(),
            'items' => [
                [
                    'product_type' => SaleProductType::Eggs->value,
                    'egg_grade_id' => $large->id,
                    'description' => 'Large Eggs (Crate)',
                    'unit' => 'crate',
                    'quantity' => 10,
                    'unit_price' => 4500,
                ],
            ],
        ])
        ->assertSessionHasErrors('items');

    expect(Sale::query()->count())->toBe(0);

    // Manager overrides with reason -> allowed
    $this->actingAs($manager)
        ->post(route('sales.store'), [
            'farm_id' => $farm->id,
            'customer_id' => $walkInCustomer->id,
            'sale_date' => now()->toDateString(),
            'reservation_override' => true,
            'reservation_override_reason' => 'Afternoon collection will replenish before booked customer pickup',
            'items' => [
                [
                    'product_type' => SaleProductType::Eggs->value,
                    'egg_grade_id' => $large->id,
                    'description' => 'Large Eggs (Crate)',
                    'unit' => 'crate',
                    'quantity' => 10,
                    'unit_price' => 4500,
                ],
            ],
        ])
        ->assertRedirect();

    $sale = Sale::query()->firstOrFail();
    expect($sale->reservation_override)->toBeTrue()
        ->and((float) $sale->total_amount)->toBe(45000.0);
});

test('sales support partial payments returns with resaleable restock and pdf invoice rendering', function (): void {
    $farm = Farm::factory()->create(['code' => 'ANK']);
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $large = EggGrade::query()->where('code', 'LARGE')->firstOrFail();

    EggStockMovement::query()->create([
        'farm_id' => $farm->id,
        'egg_grade_id' => $large->id,
        'movement_date' => now()->toDateString(),
        'type' => EggStockMovementType::ProductionIn,
        'quantity_eggs' => 600,
        'balance_after_eggs' => 600,
        'recorded_by' => $manager->id,
    ]);

    $customer = Customer::factory()->create();

    // Sell 10 crates @ 4,000 = 40,000 with 15,000 paid upfront
    $this->actingAs($manager)
        ->post(route('sales.store'), [
            'farm_id' => $farm->id,
            'customer_id' => $customer->id,
            'sale_date' => now()->toDateString(),
            'amount_paid' => 15000,
            'payment_method' => PaymentMethod::Cash->value,
            'items' => [
                [
                    'product_type' => SaleProductType::Eggs->value,
                    'egg_grade_id' => $large->id,
                    'description' => 'Large Eggs (Crate)',
                    'unit' => 'crate',
                    'quantity' => 10,
                    'unit_price' => 4000,
                ],
            ],
        ])
        ->assertRedirect();

    /** @var Sale $sale */
    $sale = Sale::query()->with('items')->firstOrFail();
    $item = $sale->items->firstOrFail();

    expect($sale->payment_status)->toBe(PaymentStatus::Partial)
        ->and((float) $sale->balance_due)->toBe(25000.0);

    // Balance after sale: 600 - 300 = 300 eggs
    expect((int) EggStockMovement::query()->where('farm_id', $farm->id)->where('egg_grade_id', $large->id)->latest('id')->value('balance_after_eggs'))
        ->toBe(300);

    // Pay remaining 25,000
    $this->actingAs($manager)
        ->post(route('sales.payments.store', $sale), [
            'payment_date' => now()->toDateString(),
            'amount' => 25000,
            'method' => PaymentMethod::BankTransfer->value,
            'reference' => 'GTB-8891',
        ])
        ->assertRedirect();

    expect($sale->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and((float) $sale->fresh()->balance_due)->toBe(0.0);

    // Return 2 resaleable crates -> returns 60 eggs to store; Return 1 damaged crate -> does NOT add eggs back
    $this->actingAs($manager)
        ->post(route('sales.returns.store', $sale), [
            'sale_item_id' => $item->id,
            'return_date' => now()->toDateString(),
            'quantity' => 2,
            'condition' => SaleReturnCondition::Resaleable->value,
            'reason' => 'Excess ordered',
        ])
        ->assertRedirect();

    expect((int) EggStockMovement::query()->where('farm_id', $farm->id)->where('egg_grade_id', $large->id)->latest('id')->value('balance_after_eggs'))
        ->toBe(360);

    $this->actingAs($manager)
        ->post(route('sales.returns.store', $sale), [
            'sale_item_id' => $item->id,
            'return_date' => now()->toDateString(),
            'quantity' => 1,
            'condition' => SaleReturnCondition::Damaged->value,
            'reason' => 'Broken crate',
        ])
        ->assertRedirect();

    expect((int) EggStockMovement::query()->where('farm_id', $farm->id)->where('egg_grade_id', $large->id)->latest('id')->value('balance_after_eggs'))
        ->toBe(360);

    // PDF Invoice generation returns valid PDF response
    $pdfResponse = $this->actingAs($manager)->get(route('sales.pdf', $sale));
    $pdfResponse->assertOk();
    expect($pdfResponse->headers->get('content-type'))->toContain('application/pdf');
});
