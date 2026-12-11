<?php

namespace App\Enums;

enum DisposalMethod: string
{
    case SpentLayerSale = 'spent_layer_sale';
    case CulledDisposal = 'culled_disposal';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::SpentLayerSale => 'Spent Layer Sale',
            self::CulledDisposal => 'Culled Disposal',
            self::Other => 'Other Disposal',
        };
    }
}
