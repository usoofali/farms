<?php

namespace App\Enums;

enum WeatherStressLevel: string
{
    case Normal = 'normal';
    case ModerateHeat = 'moderate_heat';
    case SevereHeat = 'severe_heat';
    case ColdStress = 'cold_stress';
    case StormRisk = 'storm_risk';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Comfortable',
            self::ModerateHeat => 'Warm (Watch Birds)',
            self::SevereHeat => 'Very Hot (Heat Risk)',
            self::ColdStress => 'Cold Risk',
            self::StormRisk => 'Heavy Rain / Wind Risk',
        };
    }
}
