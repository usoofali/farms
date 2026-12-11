<?php

namespace Database\Seeders;

use App\Enums\FinancialAccountType;
use App\Models\Farm;
use App\Models\FinancialAccount;
use Illuminate\Database\Seeder;

class FinancialAccountSeeder extends Seeder
{
    /**
     * Seed default cash boxes per farm and company bank account.
     */
    public function run(): void
    {
        $gusau = Farm::query()->where('code', 'GUS')->first();
        $anka = Farm::query()->where('code', 'ANK')->first();

        $accounts = [
            [
                'code' => 'CASH-GUS',
                'farm_id' => $gusau?->id,
                'name' => 'Gusau Farm Cash',
                'type' => FinancialAccountType::Cash,
                'opening_balance' => 0,
                'current_balance' => 0,
                'is_active' => true,
                'notes' => 'Daily cash sales and petty cash box at Gusau Farm.',
            ],
            [
                'code' => 'CASH-ANK',
                'farm_id' => $anka?->id,
                'name' => 'Anka Farm Cash',
                'type' => FinancialAccountType::Cash,
                'opening_balance' => 0,
                'current_balance' => 0,
                'is_active' => true,
                'notes' => 'Daily cash sales and petty cash box at Anka Farm.',
            ],
            [
                'code' => 'BANK-MAIN',
                'farm_id' => null,
                'name' => 'Anka Integrated Farms Bank',
                'type' => FinancialAccountType::Bank,
                'bank_name' => 'Main Commercial Bank',
                'opening_balance' => 0,
                'current_balance' => 0,
                'is_active' => true,
                'notes' => 'Main company bank account for wholesale transfers and supplier bills.',
            ],
        ];

        foreach ($accounts as $account) {
            FinancialAccount::query()->firstOrCreate(
                ['code' => $account['code']],
                $account,
            );
        }
    }
}
