<?php

namespace App\Enums;

enum AlertType: string
{
    case VaccinationDue = 'vaccination_due';
    case VaccinationOverdue = 'vaccination_overdue';
    case LowStock = 'low_stock';
    case AbnormalMortality = 'abnormal_mortality';
    case MedicalProductionDrop = 'medical_production_drop';
    case SpentLayerRemoval = 'spent_layer_removal';
    case FeedDepletion = 'feed_depletion';
    case BookingSlippage = 'booking_slippage';
    case WeatherAdvisory = 'weather_advisory';

    public function label(): string
    {
        return match ($this) {
            self::VaccinationDue => 'Vaccine Due Soon',
            self::VaccinationOverdue => 'Missed / Overdue Vaccine',
            self::LowStock => 'Low Store Stock',
            self::AbnormalMortality => 'High Bird Deaths',
            self::MedicalProductionDrop => 'Egg Drop — Check Bird Health',
            self::SpentLayerRemoval => 'Old Layers Ready to Remove',
            self::FeedDepletion => 'Feed Running Out Soon',
            self::BookingSlippage => 'Booking Behind Schedule',
            self::WeatherAdvisory => 'Bad Weather Forecast',
        };
    }
}
