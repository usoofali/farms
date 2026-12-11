<?php

namespace App\Enums;

enum MortalityType: string
{
    case Mortality = 'mortality';
    case Culling = 'culling';

    public function label(): string
    {
        return match ($this) {
            self::Mortality => 'Natural Mortality',
            self::Culling => 'Deliberate Culling',
        };
    }
}
