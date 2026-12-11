<?php

namespace App\Enums;

enum SaleProductType: string
{
    case Eggs = 'eggs';
    case SpentLayers = 'spent_layers';
    case Manure = 'manure';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Eggs => 'Eggs',
            self::SpentLayers => 'Old Layers',
            self::Manure => 'Manure',
            self::Other => 'Other',
        };
    }
}
