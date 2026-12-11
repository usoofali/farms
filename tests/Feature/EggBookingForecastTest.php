<?php

use App\Actions\Flock\RegisterBatchAction;
use App\Enums\BookingDepositType;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Enums\EggStockMovementType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\EggBooking;
use App\Models\EggBookingDeposit;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\Pen;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SystemSettingSeeder;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, EggGradeSeeder::class, SystemSettingSeeder::class]);
});

test('booking simulator accounts for stock existing commitments and rolling daily laying speed', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 5000]);
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'hatch_date' => now()->subWeeks(30)->toDateString(),
        'arrival_date' => now()->subWeeks(30)->toDateString(),
        'initial_quantity' => 3000,
    ], $manager);

    $allocation = FlockAllocation::query()
        ->where('poultry_batch_id', $batch->id)
        ->firstOrFail();

    $large = EggGrade::query()->where('code', 'LARGE')->firstOrFail();

    // Daily production over last 2 days: 100 crates/day (3000 eggs/day)
    EggProduction::query()->create([
        'farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'poultry_batch_id' => $batch->id,
        'flock_allocation_id' => $allocation->id,
        'egg_grade_id' => $large->id,
        'production_date' => now()->subDay()->toDateString(),
        'quantity_eggs' => 3000,
        'recorded_by' => $manager->id,
    ]);
    EggProduction::query()->create([
        'farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'poultry_batch_id' => $batch->id,
        'flock_allocation_id' => $allocation->id,
        'egg_grade_id' => $large->id,
        'production_date' => now()->toDateString(),
        'quantity_eggs' => 3000,
        'recorded_by' => $manager->id,
    ]);

    // Current stock: 50 crates (1500 eggs)
    EggStockMovement::query()->create([
        'farm_id' => $farm->id,
        'egg_grade_id' => $large->id,
        'movement_date' => now()->toDateString(),
        'type' => EggStockMovementType::ProductionIn,
        'quantity_eggs' => 1500,
        'balance_after_eggs' => 1500,
        'recorded_by' => $manager->id,
    ]);

    $customer = Customer::factory()->create();

    // First queued booking reserves 80 crates (exceeds current 50 in stock)
    $this->actingAs($manager)
        ->post(route('bookings.store'), [
            'fulfillment_scope' => BookingScope::SingleFarm->value,
            'farm_id' => $farm->id,
            'customer_id' => $customer->id,
            'egg_grade_id' => $large->id,
            'crates_ordered' => 80,
            'deposit_amount' => 50000,
            'deposit_method' => PaymentMethod::BankTransfer->value,
        ])
        ->assertRedirect();

    $response = $this->actingAs($manager)
        ->postJson(route('bookings.simulate'), [
            'fulfillment_scope' => BookingScope::SingleFarm->value,
            'farm_id' => $farm->id,
            'egg_grade_id' => $large->id,
            'crates_ordered' => 150,
        ]);

    $response->assertOk()
        ->assertJsonPath('current_saleable_crates', 50)
        ->assertJsonPath('existing_committed_crates', 80)
        ->assertJsonPath('net_available_now_crates', 0)
        ->assertJsonPath('rolling_daily_crates', 100);

    // Cumulative needed = (80 + 150) - 50 = 180 crates; safe daily = 90 crates/day -> 2 days + 1 buffer = 3 days
    expect($response->json('days_to_ready'))->toBe(3);
});

test('fifo booking can be reordered partially fulfilled with deposit credit and cancelled with refund', function (): void {
    $farm = Farm::factory()->create(['code' => 'ANK']);
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $large = EggGrade::query()->where('code', 'LARGE')->firstOrFail();

    // Stock: 60 crates (1800 eggs)
    EggStockMovement::query()->create([
        'farm_id' => $farm->id,
        'egg_grade_id' => $large->id,
        'movement_date' => now()->toDateString(),
        'type' => EggStockMovementType::ProductionIn,
        'quantity_eggs' => 1800,
        'balance_after_eggs' => 1800,
        'recorded_by' => $manager->id,
    ]);

    $custA = Customer::factory()->create(['name' => 'Buyer One']);
    $custB = Customer::factory()->create(['name' => 'Buyer Two']);

    $this->actingAs($manager)->post(route('bookings.store'), [
        'fulfillment_scope' => BookingScope::SingleFarm->value,
        'farm_id' => $farm->id,
        'customer_id' => $custA->id,
        'egg_grade_id' => $large->id,
        'crates_ordered' => 30,
        'agreed_crate_price' => 4500,
        'deposit_amount' => 40000,
        'deposit_method' => PaymentMethod::Cash->value,
    ])->assertRedirect();

    $this->actingAs($manager)->post(route('bookings.store'), [
        'fulfillment_scope' => BookingScope::SingleFarm->value,
        'farm_id' => $farm->id,
        'customer_id' => $custB->id,
        'egg_grade_id' => $large->id,
        'crates_ordered' => 20,
        'deposit_amount' => 15000,
        'deposit_method' => PaymentMethod::Cash->value,
    ])->assertRedirect();

    $bookingA = EggBooking::query()->where('customer_id', $custA->id)->firstOrFail();
    $bookingB = EggBooking::query()->where('customer_id', $custB->id)->firstOrFail();

    expect($bookingA->queue_position)->toBe(1)
        ->and($bookingB->queue_position)->toBe(2);

    // Reorder: move Buyer Two ahead of Buyer One
    $this->actingAs($manager)
        ->post(route('bookings.reorder'), [
            'ordered_ids' => [$bookingB->id, $bookingA->id],
            'reason' => 'Buyer Two arrived with truck',
        ])
        ->assertRedirect();

    expect($bookingB->fresh()->queue_position)->toBe(1)
        ->and($bookingA->fresh()->queue_position)->toBe(2);

    // Partial pickup on booking A (10 crates @ 4500 = 45,000; 40,000 deposit applied automatically + 5,000 cash)
    $this->actingAs($manager)
        ->post(route('bookings.fulfill', $bookingA), [
            'crates_to_fulfill' => 10,
            'fulfillment_date' => now()->toDateString(),
            'amount_paid' => 5000,
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->assertRedirect();

    $bookingA->refresh();
    /** @var Sale $sale */
    $sale = Sale::query()->where('egg_booking_id', $bookingA->id)->firstOrFail();

    expect($bookingA->status)->toBe(BookingStatus::PartiallyFulfilled)
        ->and($bookingA->crates_fulfilled)->toBe(10)
        ->and($bookingA->crates_remaining)->toBe(20)
        ->and($bookingA->availableDepositCredit())->toBe(0.0)
        ->and((float) $sale->total_amount)->toBe(45000.0)
        ->and((float) $sale->amount_paid)->toBe(45000.0)
        ->and($sale->payment_status)->toBe(PaymentStatus::Paid);

    // Cancel booking B and verify deposit refund ledger entry
    $this->actingAs($manager)
        ->post(route('bookings.cancel', $bookingB), [
            'reason' => 'Buyer cancelled pickup',
        ])
        ->assertRedirect();

    expect($bookingB->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($bookingB->fresh()->crates_remaining)->toBe(0)
        ->and($bookingB->fresh()->availableDepositCredit())->toBe(0.0)
        ->and(EggBookingDeposit::query()
            ->where('egg_booking_id', $bookingB->id)
            ->where('type', BookingDepositType::Refund->value)
            ->sum('amount'))->toEqual(15000.0);
});
