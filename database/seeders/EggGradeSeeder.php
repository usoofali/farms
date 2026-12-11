<?php

namespace Database\Seeders;

use App\Models\EggGrade;
use Illuminate\Database\Seeder;

class EggGradeSeeder extends Seeder
{
    /**
     * Seed the default commercial egg grades (30 eggs per crate).
     */
    public function run(): void
    {
        $grades = [
            [
                'code' => 'JUMBO',
                'name' => 'Jumbo',
                'eggs_per_crate' => 30,
                'default_crate_price' => 5800.00,
                'default_egg_weight_g' => 70.00,
                'is_saleable' => true,
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'LARGE',
                'name' => 'Large',
                'eggs_per_crate' => 30,
                'default_crate_price' => 5400.00,
                'default_egg_weight_g' => 63.00,
                'is_saleable' => true,
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'code' => 'MEDIUM',
                'name' => 'Medium',
                'eggs_per_crate' => 30,
                'default_crate_price' => 5000.00,
                'default_egg_weight_g' => 55.00,
                'is_saleable' => true,
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'code' => 'SMALL',
                'name' => 'Small',
                'eggs_per_crate' => 30,
                'default_crate_price' => 4500.00,
                'default_egg_weight_g' => 48.00,
                'is_saleable' => true,
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'code' => 'PULLET',
                'name' => 'Pullet',
                'eggs_per_crate' => 30,
                'default_crate_price' => 4000.00,
                'default_egg_weight_g' => 42.00,
                'is_saleable' => true,
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'code' => 'CRACKED',
                'name' => 'Cracked / Damaged',
                'eggs_per_crate' => 30,
                'default_crate_price' => 2000.00,
                'default_egg_weight_g' => 55.00,
                'is_saleable' => false,
                'sort_order' => 6,
                'is_active' => true,
            ],
        ];

        foreach ($grades as $grade) {
            EggGrade::query()->updateOrCreate(
                ['code' => $grade['code']],
                $grade,
            );
        }
    }
}
