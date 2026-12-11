<?php

namespace Database\Seeders;

use App\Models\VaccinationSchedule;
use Illuminate\Database\Seeder;

class VaccinationScheduleSeeder extends Seeder
{
    /**
     * Seed standard commercial layer vaccination schedule templates.
     */
    public function run(): void
    {
        $schedules = [
            [
                'name' => 'Marek\'s Disease (Hatchery / Day 1)',
                'vaccine_name' => 'Marek\'s HVT',
                'target_age_days' => 1,
                'administration_method' => 'Subcutaneous Injection',
                'dosage_notes' => '1 dose per chick on arrival / hatchery.',
                'is_active' => true,
            ],
            [
                'name' => 'Newcastle Hitchner B1 (Week 1)',
                'vaccine_name' => 'Newcastle Hitchner B1',
                'target_age_days' => 7,
                'administration_method' => 'Drinking Water / Eye Drop',
                'dosage_notes' => 'Withhold water 2 hours before giving.',
                'is_active' => true,
            ],
            [
                'name' => 'Gumboro 1st Dose (Day 10)',
                'vaccine_name' => 'IBD (Gumboro)',
                'target_age_days' => 10,
                'administration_method' => 'Drinking Water',
                'dosage_notes' => 'Give early morning in clean water.',
                'is_active' => true,
            ],
            [
                'name' => 'Newcastle Lasota 1st Dose (Week 3)',
                'vaccine_name' => 'Newcastle Lasota',
                'target_age_days' => 21,
                'administration_method' => 'Drinking Water',
                'dosage_notes' => 'Add vitamins for 2 days after vaccination.',
                'is_active' => true,
            ],
            [
                'name' => 'Gumboro 2nd Dose (Week 4)',
                'vaccine_name' => 'IBD (Gumboro Booster)',
                'target_age_days' => 28,
                'administration_method' => 'Drinking Water',
                'dosage_notes' => 'Second booster dose.',
                'is_active' => true,
            ],
            [
                'name' => 'Fowl Pox (Week 6)',
                'vaccine_name' => 'Fowl Pox',
                'target_age_days' => 42,
                'administration_method' => 'Wing Web Stab',
                'dosage_notes' => 'Check wing web take after 7 days.',
                'is_active' => true,
            ],
            [
                'name' => 'Newcastle Komarov (Week 8)',
                'vaccine_name' => 'Newcastle Komarov',
                'target_age_days' => 56,
                'administration_method' => 'Intramuscular Injection',
                'dosage_notes' => '0.5ml per bird.',
                'is_active' => true,
            ],
            [
                'name' => 'Point-of-Lay Booster (Week 16)',
                'vaccine_name' => 'ND + IB + EDS Killed',
                'target_age_days' => 112,
                'administration_method' => 'Intramuscular Injection',
                'dosage_notes' => 'Before transfer to laying pens.',
                'is_active' => true,
            ],
        ];

        foreach ($schedules as $schedule) {
            VaccinationSchedule::query()->updateOrCreate(
                ['name' => $schedule['name']],
                $schedule,
            );
        }
    }
}
