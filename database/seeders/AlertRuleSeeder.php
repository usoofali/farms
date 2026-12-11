<?php

namespace Database\Seeders;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\AlertRule;
use Illuminate\Database\Seeder;

class AlertRuleSeeder extends Seeder
{
    /**
     * Seed default operational, lifecycle, booking, and weather alert rules.
     */
    public function run(): void
    {
        $rules = [
            [
                'code' => 'vaccination_due_soon',
                'name' => 'Vaccine Due Within 3 Days',
                'alert_type' => AlertType::VaccinationDue,
                'severity' => AlertSeverity::Info,
                'criteria' => ['days_ahead' => 3],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Reminds managers before a flock vaccine is due.',
            ],
            [
                'code' => 'vaccination_overdue',
                'name' => 'Missed / Overdue Vaccine',
                'alert_type' => AlertType::VaccinationOverdue,
                'severity' => AlertSeverity::Critical,
                'criteria' => ['days_overdue' => 0],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Urgent warning when a scheduled vaccine date has passed.',
            ],
            [
                'code' => 'low_store_stock',
                'name' => 'Low Store Stock',
                'alert_type' => AlertType::LowStock,
                'severity' => AlertSeverity::Warning,
                'criteria' => ['use_item_reorder_level' => true],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Warns when feed, medicine, or crates drop to reorder level.',
            ],
            [
                'code' => 'abnormal_mortality',
                'name' => 'Sudden High Bird Deaths (24h)',
                'alert_type' => AlertType::AbnormalMortality,
                'severity' => AlertSeverity::Critical,
                'criteria' => ['max_daily_mortality_pct' => 1.0],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Flags a flock if natural deaths in 1 day reach the threshold %.',
            ],
            [
                'code' => 'medical_production_drop',
                'name' => 'Young Layer Egg Drop (Medical Check)',
                'alert_type' => AlertType::MedicalProductionDrop,
                'severity' => AlertSeverity::Critical,
                'criteria' => [
                    'min_age_weeks' => 22,
                    'max_age_weeks' => 104,
                    'min_production_pct' => 60.0,
                    'sustained_days' => 3,
                ],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Alerts vet/manager when laying hens under 2 years drop below expected production.',
            ],
            [
                'code' => 'spent_layer_removal',
                'name' => 'Old Layers Ready for Sale / Removal',
                'alert_type' => AlertType::SpentLayerRemoval,
                'severity' => AlertSeverity::Warning,
                'criteria' => [
                    'min_age_weeks' => 78,
                    'max_production_pct' => 55.0,
                    'sustained_days' => 7,
                    'min_feed_cost_coverage_pct' => 110.0,
                ],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Suggests culling/selling older layers when egg income barely covers feed cost.',
            ],
            [
                'code' => 'feed_depletion_days',
                'name' => 'Feed Running Out Soon',
                'alert_type' => AlertType::FeedDepletion,
                'severity' => AlertSeverity::Warning,
                'criteria' => ['min_days_remaining' => 5],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Estimates days left based on recent feed usage and alerts before running out.',
            ],
            [
                'code' => 'booking_slippage',
                'name' => 'Customer Egg Booking Behind Schedule',
                'alert_type' => AlertType::BookingSlippage,
                'severity' => AlertSeverity::Warning,
                'criteria' => ['flag_at_risk' => true],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Flags waiting customer egg bookings whose promised pickup date is now at risk.',
            ],
            [
                'code' => 'weather_advisory',
                'name' => '4-Day Heat, Cold, or Storm Risk',
                'alert_type' => AlertType::WeatherAdvisory,
                'severity' => AlertSeverity::Warning,
                'criteria' => ['days_ahead' => 4],
                'notify_email' => true,
                'is_active' => true,
                'description' => 'Alerts managers ahead of forecasted heat waves, cold nights, or heavy storms.',
            ],
        ];

        foreach ($rules as $rule) {
            AlertRule::query()->updateOrCreate(
                ['code' => $rule['code']],
                $rule,
            );
        }
    }
}
