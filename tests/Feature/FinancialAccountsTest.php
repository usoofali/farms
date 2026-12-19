<?php

use App\Enums\FinancialAccountType;
use App\Enums\FinancialTransactionType;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\User;
use Database\Seeders\FinancialAccountSeeder;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class]);
});

test('financial accounts track inflows outflows insufficient-funds guard and cash-to-bank transfers atomically', function (): void {
    $gusau = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $anka = Farm::factory()->create(['code' => 'ANK', 'name' => 'Anka Farm']);
    $this->seed([FinancialAccountSeeder::class]);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($gusau->id, ['is_primary' => true]);

    $cashGusau = FinancialAccount::query()->where('code', 'CASH-GUS')->firstOrFail();
    $bankMain = FinancialAccount::query()->where('code', 'BANK-MAIN')->firstOrFail();
    $cashAnka = FinancialAccount::query()->where('code', 'CASH-ANK')->firstOrFail();

    // Manager cannot record money in unassigned Anka farm cash box
    $this->actingAs($manager)
        ->post(route('finance.accounts.transactions.store'), [
            'financial_account_id' => $cashAnka->id,
            'transaction_date' => now()->toDateString(),
            'type' => FinancialTransactionType::Inflow->value,
            'amount' => 10000,
            'category' => 'egg_sales',
            'description' => 'Should fail farm scope',
        ])
        ->assertForbidden();

    // Record 120,000 inflow into Gusau Cash
    $this->actingAs($manager)
        ->post(route('finance.accounts.transactions.store'), [
            'financial_account_id' => $cashGusau->id,
            'transaction_date' => now()->toDateString(),
            'type' => FinancialTransactionType::Inflow->value,
            'amount' => 120000,
            'category' => 'egg_sales',
            'description' => 'Afternoon egg sales cash',
        ])
        ->assertRedirect();

    expect((float) $cashGusau->fresh()->current_balance)->toBe(120000.0);

    // Outflow exceeding balance is rejected
    $this->actingAs($manager)
        ->post(route('finance.accounts.transactions.store'), [
            'financial_account_id' => $cashGusau->id,
            'transaction_date' => now()->toDateString(),
            'type' => FinancialTransactionType::Outflow->value,
            'amount' => 150000,
            'category' => 'expense',
            'description' => 'Too large',
        ])
        ->assertSessionHasErrors('amount');

    // Transfer 80,000 from Gusau Cash to Company Bank
    $this->actingAs($manager)
        ->post(route('finance.accounts.transfers.store'), [
            'from_account_id' => $cashGusau->id,
            'to_account_id' => $bankMain->id,
            'transaction_date' => now()->toDateString(),
            'amount' => 80000,
            'description' => 'Bank cash deposit slip #104',
        ])
        ->assertRedirect();

    expect((float) $cashGusau->fresh()->current_balance)->toBe(40000.0)
        ->and((float) $bankMain->fresh()->current_balance)->toBe(80000.0)
        ->and(FinancialTransaction::query()->count())->toBe(3);

    // Create a new POS account with opening balance
    $this->actingAs($manager)
        ->post(route('finance.accounts.store'), [
            'farm_id' => $gusau->id,
            'name' => 'Gusau POS Terminal',
            'code' => 'POS-GUS',
            'type' => FinancialAccountType::MobileMoney->value,
            'opening_balance' => 25000,
        ])
        ->assertRedirect();

    expect((float) FinancialAccount::query()->where('code', 'POS-GUS')->value('current_balance'))->toBe(25000.0);
})->skip('Cash & Bank routes are disabled per current product requirements.');
