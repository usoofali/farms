<?php

use App\Enums\AlertSeverity;
use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Enums\FinancialAccountType;
use App\Enums\FinancialTransactionType;
use App\Enums\InventoryCategory;
use App\Enums\InventoryTransactionType;
use App\Enums\PermissionName;
use App\Enums\UserRole;
use App\Models\Alert;
use App\Models\Customer;
use App\Models\EggBooking;
use App\Models\EggGrade;
use App\Models\Farm;
use App\Models\FinancialAccount;
use App\Models\InventoryItem;
use App\Models\User;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, EggGradeSeeder::class]);
});

test('inventory transactions block read-only viewers transfer types and unauthorized negative stock', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);

    $viewer = User::factory()->create();
    $viewer->givePermissionTo([PermissionName::InventoryView->value]);
    $viewer->farms()->attach($farm->id, ['is_primary' => true]);

    $issuer = User::factory()->create();
    $issuer->givePermissionTo([PermissionName::InventoryView->value, PermissionName::InventoryIssue->value]);
    $issuer->farms()->attach($farm->id, ['is_primary' => true]);

    $item = InventoryItem::query()->create([
        'farm_id' => $farm->id,
        'sku' => 'GUS-MASH',
        'name' => 'Layer Mash 25kg',
        'category' => InventoryCategory::Feed,
        'base_unit' => 'kg',
        'default_pack_unit' => 'bag_25kg',
        'pack_weight_kg' => 25,
        'current_stock' => 250,
        'reorder_level' => 50,
        'unit_cost' => 600,
    ]);

    // Read-only inventory.view cannot post inventory transactions or create items
    $this->actingAs($viewer)
        ->post(route('inventory.transactions.store'), [
            'inventory_item_id' => $item->id,
            'type' => InventoryTransactionType::Issue->value,
            'input_quantity' => 2,
            'input_unit' => 'bag_25kg',
            'transaction_date' => now()->toDateString(),
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->post(route('inventory.items.store'), [
            'farm_id' => $farm->id,
            'sku' => 'NEW-SKU',
            'name' => 'New Item',
            'category' => InventoryCategory::Feed->value,
            'base_unit' => 'kg',
            'default_pack_unit' => 'bag_25kg',
            'pack_weight_kg' => 25,
            'reorder_level' => 10,
            'unit_cost' => 500,
        ])
        ->assertForbidden();

    // Issuer cannot use transfer_in on direct inventory.transactions.store or allow_negative without inventory.adjust
    $this->actingAs($issuer)
        ->post(route('inventory.transactions.store'), [
            'inventory_item_id' => $item->id,
            'type' => InventoryTransactionType::TransferIn->value,
            'input_quantity' => 5,
            'input_unit' => 'bag_25kg',
            'transaction_date' => now()->toDateString(),
        ])
        ->assertForbidden();

    $this->actingAs($issuer)
        ->post(route('inventory.transactions.store'), [
            'inventory_item_id' => $item->id,
            'type' => InventoryTransactionType::Issue->value,
            'input_quantity' => 20,
            'input_unit' => 'bag_25kg',
            'transaction_date' => now()->toDateString(),
            'allow_negative' => true,
        ])
        ->assertForbidden();
});

test('single-farm users cannot manage cross-farm or pooled egg bookings or company-wide accounts', function (): void {
    $gusau = Farm::factory()->create(['code' => 'GUS']);
    $anka = Farm::factory()->create(['code' => 'ANK']);

    $gusauOfficer = User::factory()->create();
    $gusauOfficer->assignRole(UserRole::SalesFinanceOfficer->value);
    $gusauOfficer->farms()->attach($gusau->id, ['is_primary' => true]);

    $customer = Customer::factory()->create();
    $fresh = EggGrade::query()->where('code', 'FRESH')->firstOrFail();

    $ankaBooking = EggBooking::query()->create([
        'booking_reference' => 'BK-ANK-TEST-001',
        'farm_id' => $anka->id,
        'fulfillment_scope' => BookingScope::SingleFarm,
        'customer_id' => $customer->id,
        'egg_grade_id' => $fresh->id,
        'crates_ordered' => 10,
        'crates_fulfilled' => 0,
        'crates_remaining' => 10,
        'queue_position' => 1,
        'projected_ready_date' => now()->addDay()->toDateString(),
        'safe_promised_date' => now()->addDays(2)->toDateString(),
        'promised_date' => now()->addDays(2)->toDateString(),
        'status' => BookingStatus::Queued,
        'is_at_risk' => false,
        'recorded_by' => $gusauOfficer->id,
    ]);

    // Cannot create or simulate pooled bookings without farms.view-all
    $this->actingAs($gusauOfficer)
        ->postJson(route('bookings.simulate'), [
            'fulfillment_scope' => BookingScope::Pooled->value,
            'crates_ordered' => 10,
        ])
        ->assertForbidden();

    $this->actingAs($gusauOfficer)
        ->post(route('bookings.store'), [
            'fulfillment_scope' => BookingScope::Pooled->value,
            'customer_id' => $customer->id,
            'crates_ordered' => 10,
        ])
        ->assertForbidden();

    // Cannot cancel or fulfill Anka's booking
    $this->actingAs($gusauOfficer)
        ->post(route('bookings.cancel', $ankaBooking))
        ->assertForbidden();

    $this->actingAs($gusauOfficer)
        ->post(route('bookings.fulfill', $ankaBooking), [
            'farm_id' => $anka->id,
            'egg_grade_id' => $fresh->id,
            'crates_to_fulfill' => 5,
            'unit_price' => 4500,
            'fulfillment_date' => now()->toDateString(),
        ])
        ->assertForbidden();

    // Company-wide account is hidden and protected from single-farm officers
    $companyBank = FinancialAccount::query()->create([
        'farm_id' => null,
        'name' => 'Head Office Bank',
        'code' => 'HQ-BANK',
        'type' => FinancialAccountType::Bank,
        'opening_balance' => 100000,
        'current_balance' => 100000,
        'is_active' => true,
    ]);

    $this->actingAs($gusauOfficer)
        ->get(route('finance.accounts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('accounts', 0));

    $this->actingAs($gusauOfficer)
        ->post(route('finance.accounts.store'), [
            'farm_id' => null,
            'name' => 'Unauthorized HQ Bank',
            'code' => 'UNAUTH-HQ',
            'type' => FinancialAccountType::Bank->value,
            'opening_balance' => 0,
        ])
        ->assertForbidden();

    $this->actingAs($gusauOfficer)
        ->post(route('finance.accounts.transactions.store'), [
            'financial_account_id' => $companyBank->id,
            'transaction_date' => now()->toDateString(),
            'type' => FinancialTransactionType::Outflow->value,
            'amount' => 1000,
            'category' => 'other',
            'description' => 'Attempt',
        ])
        ->assertForbidden();
});

test('user and role management prevent privilege escalation and protect system-admin role', function (): void {
    $subAdmin = User::factory()->create();
    $subAdmin->givePermissionTo([
        PermissionName::UsersView->value,
        PermissionName::UsersCreate->value,
        PermissionName::UsersUpdate->value,
        PermissionName::RolesView->value,
        PermissionName::RolesCreate->value,
        PermissionName::RolesUpdate->value,
    ]);

    // Cannot assign system-admin role
    $this->actingAs($subAdmin)
        ->post(route('admin.users.store'), [
            'name' => 'Escalated User',
            'email' => 'escalate@ankafarms.test',
            'password' => 'Password123!@#',
            'password_confirmation' => 'Password123!@#',
            'roles' => [UserRole::SystemAdmin->value],
            'permissions' => [],
        ])
        ->assertForbidden();

    // Cannot create a role with permissions the actor does not hold
    $this->actingAs($subAdmin)
        ->post(route('admin.roles.store'), [
            'name' => 'rogue-role',
            'permissions' => [PermissionName::SettingsManage->value],
        ])
        ->assertForbidden();

    // Cannot edit system-admin role
    $sysAdminRole = Role::findByName(UserRole::SystemAdmin->value, 'web');
    $this->actingAs($subAdmin)
        ->put(route('admin.roles.update', $sysAdminRole), [
            'name' => UserRole::SystemAdmin->value,
            'permissions' => [PermissionName::UsersView->value],
        ])
        ->assertForbidden();
});

test('financial reports dashboard props and alert acknowledgement obey granular permissions', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);

    $supervisor = User::factory()->create();
    $supervisor->assignRole(UserRole::FarmSupervisor->value);
    $supervisor->farms()->attach($farm->id, ['is_primary' => true]);

    // Supervisor can view operational reports, but NOT financial reports
    $this->actingAs($supervisor)
        ->get(route('reports.index', ['type' => 'daily_pen_summary']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('reportTypes', 4));

    $this->actingAs($supervisor)
        ->get(route('reports.index', ['type' => 'income_expenditure']))
        ->assertForbidden();

    $this->actingAs($supervisor)
        ->get(route('reports.export.csv', ['type' => 'sales_receivables']))
        ->assertForbidden();

    // Dashboard strips unauthorized financial data for supervisor
    $this->actingAs($supervisor)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('expenseSummary', null)
            ->where('kpi.income_expenditure.sales_billed', 0)
            ->where('kpi.income_expenditure.cash_collected', 0));

    // Read-only alert viewer cannot acknowledge alerts without alerts.acknowledge
    $alertViewer = User::factory()->create();
    $alertViewer->givePermissionTo([PermissionName::AlertsView->value]);
    $alertViewer->farms()->attach($farm->id, ['is_primary' => true]);

    $alert = Alert::query()->create([
        'farm_id' => $farm->id,
        'alert_type' => AlertType::LowStock,
        'severity' => AlertSeverity::Warning,
        'status' => AlertStatus::Open,
        'dedupe_key' => "low_stock:farm:{$farm->id}",
        'title' => 'Low Feed',
        'message' => 'Feed is low.',
        'triggered_at' => now(),
    ]);

    $this->actingAs($alertViewer)
        ->post(route('alerts.acknowledge', $alert))
        ->assertForbidden();

    $this->actingAs($supervisor)
        ->post(route('alerts.acknowledge', $alert))
        ->assertRedirect();
});
