<?php

namespace App\Enums;

enum SaleReturnCondition: string
{
    case Resaleable = 'resaleable';
    case Damaged = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::Resaleable => 'Good (Back to Store)',
            self::Damaged => 'Broken / Damaged',
        };
    }
}
