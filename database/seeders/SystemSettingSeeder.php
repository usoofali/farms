<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    /**
     * Seed default operational and financial settings.
     */
    public function run(): void
    {
        $settings = [
            [
                'group' => 'general',
                'key' => 'currency',
                'value' => ['value' => 'NGN', 'symbol' => '₦'],
                'description' => 'Default system currency code and display symbol.',
            ],
            [
                'group' => 'production',
                'key' => 'eggs_per_crate',
                'value' => ['value' => 30],
                'description' => 'Default number of eggs in one standard commercial crate.',
            ],
            [
                'group' => 'bookings',
                'key' => 'booking_safety_factor',
                'value' => ['value' => 0.90],
                'description' => 'Safety multiplier applied to rolling 14-day production average when estimating customer booking dates.',
            ],
            [
                'group' => 'bookings',
                'key' => 'booking_buffer_days',
                'value' => ['value' => 1],
                'description' => 'Extra buffer days added to estimated ready date to generate the safe promised date.',
            ],
            [
                'group' => 'flock_alerts',
                'key' => 'layer_medical_alert_max_age_weeks',
                'value' => ['value' => 104],
                'description' => 'Maximum flock age (in weeks) below which production drops trigger a medical attention alert.',
            ],
            [
                'group' => 'flock_alerts',
                'key' => 'spent_layer_min_age_weeks',
                'value' => ['value' => 78],
                'description' => 'Minimum flock age (in weeks) at which sustained low production triggers a spent-layer removal advisory.',
            ],
        ];

        foreach ($settings as $setting) {
            SystemSetting::query()->updateOrCreate(
                ['key' => $setting['key']],
                $setting,
            );
        }
    }
}
