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
        // Preliminary setup safe to run in production (idempotent firstOrCreate).
        $this->call([
            RoleAndPermissionSeeder::class,
            SystemSettingSeeder::class,
            EggGradeSeeder::class,
            VaccinationScheduleSeeder::class,
            ExpenseCategorySeeder::class,
            AlertRuleSeeder::class,
        ]);

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@ankafarms.com'],
            [
                'name' => 'Anka System Admin',
                'job_title' => 'System Administrator',
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ],
        );

        if (! $admin->hasRole(UserRole::SystemAdmin->value)) {
            $admin->assignRole(UserRole::SystemAdmin->value);
        }

        // Demo farms and sample operational data are only seeded in local/testing environments.
        if (app()->environment(['local', 'testing'])) {
            $this->call([
                FarmSeeder::class,
                ComprehensiveFarmDataSeeder::class,
            ]);
        }
    }
}
