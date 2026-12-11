<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use Illuminate\Database\Seeder;

class ExpenseCategorySeeder extends Seeder
{
    /**
     * Seed practical poultry farm expense categories.
     */
    public function run(): void
    {
        $categories = [
            ['code' => 'FEED', 'name' => 'Feed & Raw Materials'],
            ['code' => 'CHICKS', 'name' => 'Day-Old Chicks / Pullets'],
            ['code' => 'HEALTH', 'name' => 'Vaccines & Drugs'],
            ['code' => 'POWER', 'name' => 'Diesel, Fuel & Power'],
            ['code' => 'LABOUR', 'name' => 'Staff Wages & Labour'],
            ['code' => 'TRANSPORT', 'name' => 'Transport & Delivery'],
            ['code' => 'PACKAGING', 'name' => 'Crates & Packaging'],
            ['code' => 'REPAIRS', 'name' => 'Pen Repairs & Maintenance'],
            ['code' => 'OTHER', 'name' => 'Other Farm Costs'],
        ];

        foreach ($categories as $category) {
            ExpenseCategory::query()->updateOrCreate(
                ['code' => $category['code']],
                [...$category, 'is_active' => true],
            );
        }
    }
}
