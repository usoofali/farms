<?php

namespace App\Enums;

enum BookingScope: string
{
    case SingleFarm = 'single_farm';
    case Pooled = 'pooled';

    public function label(): string
    {
        return match ($this) {
            self::SingleFarm => 'Single Farm',
            self::Pooled => 'All Farms Combined',
        };
    }
}
