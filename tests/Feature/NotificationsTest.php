<?php

use App\Actions\Flock\RegisterBatchAction;
use App\Enums\ApprovalStatus;
use App\Enums\BookingScope;
use App\Enums\EggStockMovementType;
use App\Enums\InventoryCategory;
use App\Enums\MortalityType;
use App\Enums\PaymentMethod;
use App\Enums\SaleProductType;
use App\Enums\UserRole;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\EggGrade;
use App\Models\EggStockMovement;
use App\Models\Farm;
use App\Models\FlockAllocation;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Models\Pen;
use App\Models\User;
use App\Notifications\CustomerBookingNotification;
use App\Notifications\SystemEventNotification;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, EggGradeSeeder::class]);
});

test('approval creation review and notifications inbox mark-read and mark-all-read work end to end', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);

    $worker = User::factory()->create(['email' => 'worker@ankafarms.test']);
    $worker->assignRole(UserRole::FarmWorker->value);
    $worker->farms()->attach($farm->id, ['is_primary' => true]);

    $manager = User::factory()->create(['email' => 'manager@ankafarms.test']);
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    // Creating a pending approval request notifies manager in-app
    $approval = ApprovalRequest::query()->create([
        'farm_id' => $farm->id,
        'action_type' => 'pen_capacity_override',
        'payload' => ['requested_birds' => 3000],
        'reason' => 'Temporary brooding need',
        'status' => ApprovalStatus::Pending,
        'requested_by' => $worker->id,
    ]);

    expect($manager->unreadNotifications()->count())->toBe(1);

    // Manager approves -> requester receives decision notification
    $this->actingAs($manager)
        ->post(route('admin.approvals.approve', $approval), [
            'review_notes' => 'Approved for 2 weeks',
        ])
        ->assertRedirect();

    expect($worker->unreadNotifications()->count())->toBe(1);

    $notificationId = $worker->unreadNotifications()->firstOrFail()->id;

    // Inbox renders, mark single read, mark all read
    $this->actingAs($worker)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('notifications/Index')
            ->where('summary.unread_count', 1));

    $this->actingAs($worker)
        ->post(route('notifications.read', $notificationId))
        ->assertRedirect();

    expect($worker->unreadNotifications()->count())->toBe(0);

    $this->actingAs($manager)
        ->post(route('notifications.read-all'))
        ->assertRedirect();

    expect($manager->unreadNotifications()->count())->toBe(0);
});

test('egg booking reserved override inter-farm transfer shortage and high mortality send in-app and email notifications', function (): void {
    Notification::fake();

    $gusau = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $anka = Farm::factory()->create(['code' => 'ANK', 'name' => 'Anka Farm']);
    $pen = Pen::factory()->create(['farm_id' => $gusau->id, 'capacity' => 3000]);

    $supervisor = User::factory()->create(['email' => 'supervisor@ankafarms.test']);
    $supervisor->assignRole(UserRole::FarmManager->value);
    $supervisor->farms()->attach($gusau->id, ['is_primary' => true]);

    $admin = User::factory()->create(['email' => 'director@ankafarms.test']);
    $admin->assignRole(UserRole::SystemAdmin->value);

    $ankaManager = User::factory()->create(['email' => 'ankamanager@ankafarms.test']);
    $ankaManager->assignRole(UserRole::FarmManager->value);
    $ankaManager->farms()->attach($anka->id, ['is_primary' => true]);

    $large = EggGrade::query()->where('code', 'LARGE')->firstOrFail();
    EggStockMovement::query()->create([
        'farm_id' => $gusau->id,
        'egg_grade_id' => $large->id,
        'movement_date' => now()->toDateString(),
        'type' => EggStockMovementType::ProductionIn,
        'quantity_eggs' => 600,
        'balance_after_eggs' => 600,
        'recorded_by' => $supervisor->id,
    ]);

    // 1. Booking with customer email sends email confirmation + manager notification
    $customer = Customer::factory()->create([
        'name' => 'Alhaji Musa Depot',
        'email' => 'musa@example.com',
    ]);

    $this->actingAs($supervisor)
        ->post(route('bookings.store'), [
            'fulfillment_scope' => BookingScope::SingleFarm->value,
            'farm_id' => $gusau->id,
            'customer_id' => $customer->id,
            'egg_grade_id' => $large->id,
            'crates_ordered' => 15,
            'deposit_amount' => 10000,
            'deposit_method' => PaymentMethod::Cash->value,
        ])
        ->assertRedirect();

    Notification::assertSentTo($admin, SystemEventNotification::class);
    Notification::assertSentOnDemand(CustomerBookingNotification::class, function ($notification, $channels, $notifiable): bool {
        return $notifiable instanceof AnonymousNotifiable
            && ($notifiable->routes['mail'] ?? null) === 'musa@example.com';
    });

    // 2. Walk-in sale with reserved-stock override notifies admin/owner
    $this->actingAs($supervisor)
        ->post(route('sales.store'), [
            'farm_id' => $gusau->id,
            'customer_id' => $customer->id,
            'sale_date' => now()->toDateString(),
            'reservation_override' => true,
            'reservation_override_reason' => 'Urgent cash buyer, afternoon eggs coming',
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

    Notification::assertSentTo($admin, SystemEventNotification::class, fn ($n): bool => $n->category === 'Reserved Egg Override');

    // 3. Inter-farm stock transfer dispatch notifies Anka manager; short receipt notifies Gusau supervisor
    $feed = InventoryItem::query()->create([
        'farm_id' => $gusau->id,
        'sku' => 'FEED-25',
        'name' => 'Layer Mash 25kg',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 500,
        'reorder_level' => 50,
        'unit_cost' => 600,
    ]);

    $this->actingAs($supervisor)
        ->post(route('inventory.transfers.dispatch'), [
            'from_farm_id' => $gusau->id,
            'to_farm_id' => $anka->id,
            'transfer_date' => now()->toDateString(),
            'items' => [
                ['inventory_item_id' => $feed->id, 'quantity' => 4, 'unit' => 'bag_25kg'],
            ],
        ])
        ->assertRedirect();

    Notification::assertSentTo($ankaManager, SystemEventNotification::class, fn ($n): bool => $n->category === 'Incoming Stock Transfer');

    /** @var InventoryTransfer $transfer */
    $transfer = InventoryTransfer::query()->with('items')->firstOrFail();

    $this->actingAs($ankaManager)
        ->post(route('inventory.transfers.receive', $transfer), [
            'received_date' => now()->toDateString(),
            'discrepancy_notes' => '1 bag torn in truck',
            'items' => [
                [
                    'id' => $transfer->items->firstOrFail()->id,
                    'quantity_received_base' => 75,
                    'discrepancy_reason' => '1 bag damaged in transit',
                ],
            ],
        ])
        ->assertRedirect();

    Notification::assertSentTo($supervisor, SystemEventNotification::class, fn ($n): bool => $n->category === 'Stock Transfer Shortage');

    // 4. High mortality event immediately triggers critical in-app + email alert
    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $gusau->id,
        'pen_id' => $pen->id,
        'hatch_date' => now()->subWeeks(20)->toDateString(),
        'arrival_date' => now()->subWeeks(20)->toDateString(),
        'initial_quantity' => 500,
    ], $supervisor);
    $allocation = FlockAllocation::query()->where('poultry_batch_id', $batch->id)->firstOrFail();

    $this->actingAs($supervisor)
        ->post(route('mortality.store'), [
            'flock_allocation_id' => $allocation->id,
            'record_date' => now()->toDateString(),
            'type' => MortalityType::Mortality->value,
            'quantity' => 15,
            'reason' => 'Sudden heat wave',
        ])
        ->assertRedirect();

    Notification::assertSentTo($admin, SystemEventNotification::class, fn ($n): bool => $n->category === 'High Bird Mortality' && $n->severity === 'critical');
});
