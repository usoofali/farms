<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            FarmSeeder::class,
            SystemSettingSeeder::class,
            EggGradeSeeder::class,
            VaccinationScheduleSeeder::class,
            ExpenseCategorySeeder::class,
            FinancialAccountSeeder::class,
            AlertRuleSeeder::class,
            ComprehensiveFarmDataSeeder::class,
        ]);

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@ankafarms.test'],
            [
                'name' => 'Anka System Admin',
                'job_title' => 'System Administrator',
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ],
        );

        $admin->syncRoles([UserRole::SystemAdmin->value]);
    }
}
