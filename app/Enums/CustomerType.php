<?php

namespace App\Enums;

enum CustomerType: string
{
    case Wholesale = 'wholesale';
    case Retail = 'retail';
    case Distributor = 'distributor';
    case WalkIn = 'walk_in';

    public function label(): string
    {
        return match ($this) {
            self::Wholesale => 'Wholesale',
            self::Retail => 'Retail',
            self::Distributor => 'Distributor',
            self::WalkIn => 'Walk-In',
        };
    }
}
