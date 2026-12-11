<?php

use App\Enums\CustomerType;
use App\Enums\PaymentMethod;
use App\Enums\SupplierCategory;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Farm;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, ExpenseCategorySeeder::class]);
});

test('customers suppliers and expenses respect permissions and farm scope', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $otherFarm = Farm::factory()->create(['code' => 'ANK']);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $worker = User::factory()->create();
    $worker->assignRole(UserRole::FarmWorker->value);
    $worker->farms()->attach($farm->id, ['is_primary' => true]);

    // Worker cannot create customers or view expenses
    $this->actingAs($worker)
        ->post(route('customers.store'), [
            'name' => 'Test Buyer',
            'customer_type' => CustomerType::Wholesale->value,
        ])
        ->assertForbidden();

    $this->actingAs($worker)
        ->get(route('expenses.index'))
        ->assertForbidden();

    // Manager creates & updates customer and supplier
    $this->actingAs($manager)
        ->post(route('customers.store'), [
            'name' => 'Gusau Egg Hub',
            'phone' => '08022223333',
            'customer_type' => CustomerType::Wholesale->value,
            'credit_limit' => 250000,
        ])
        ->assertRedirect();

    $customer = Customer::query()->where('name', 'Gusau Egg Hub')->firstOrFail();

    $this->actingAs($manager)
        ->put(route('customers.update', $customer), [
            'name' => 'Gusau Egg Hub Ltd',
            'phone' => '08022223333',
            'customer_type' => CustomerType::Distributor->value,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect($customer->fresh()->name)->toBe('Gusau Egg Hub Ltd')
        ->and($customer->fresh()->customer_type)->toBe(CustomerType::Distributor);

    $this->actingAs($manager)
        ->post(route('suppliers.store'), [
            'name' => 'Sokoto Hatcheries',
            'category' => SupplierCategory::Chicks->value,
            'phone' => '08055556666',
        ])
        ->assertRedirect();

    expect(Supplier::query()->where('name', 'Sokoto Hatcheries')->exists())->toBeTrue();

    // Expense creation blocked on unassigned farm, allowed on assigned farm, and admin can delete
    $category = ExpenseCategory::query()->firstOrFail();

    $this->actingAs($manager)
        ->post(route('expenses.store'), [
            'farm_id' => $otherFarm->id,
            'expense_category_id' => $category->id,
            'expense_date' => now()->toDateString(),
            'description' => 'Fuel',
            'amount' => 15000,
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('expenses.store'), [
            'farm_id' => $farm->id,
            'expense_category_id' => $category->id,
            'expense_date' => now()->toDateString(),
            'description' => 'Generator Diesel',
            'amount' => 45000,
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->assertRedirect();

    $expense = Expense::query()->firstOrFail();
    expect((float) $expense->amount)->toBe(45000.0);

    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $this->actingAs($admin)
        ->delete(route('expenses.destroy', $expense))
        ->assertRedirect();

    expect(Expense::query()->count())->toBe(0);
});
