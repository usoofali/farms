<?php

namespace Database\Seeders;

use App\Models\EggGrade;
use Illuminate\Database\Seeder;

class EggGradeSeeder extends Seeder
{
    /**
     * Seed the default ungraded commercial egg classifications (30 eggs per crate).
     */
    public function run(): void
    {
        $grades = [
            [
                'code' => 'FRESH',
                'name' => 'Fresh Eggs',
                'eggs_per_crate' => 30,
                'default_crate_price' => 4500.00,
                'default_egg_weight_g' => 60.00,
                'is_saleable' => true,
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'CRACKED',
                'name' => 'Cracked / Damaged',
                'eggs_per_crate' => 30,
                'default_crate_price' => 2000.00,
                'default_egg_weight_g' => 55.00,
                'is_saleable' => false,
                'sort_order' => 2,
                'is_active' => true,
            ],
        ];

        foreach ($grades as $grade) {
            EggGrade::query()->updateOrCreate(
                ['code' => $grade['code']],
                $grade,
            );
        }

        EggGrade::query()
            ->whereIn('code', ['JUMBO', 'LARGE', 'MEDIUM', 'SMALL', 'PULLET'])
            ->update(['is_active' => false]);
    }
}
