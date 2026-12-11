<?php

namespace App\Enums;

enum EggStockMovementType: string
{
    case ProductionIn = 'production_in';
    case SaleOut = 'sale_out';
    case ReturnIn = 'return_in';
    case DamagedWriteoff = 'damaged_writeoff';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::ProductionIn => 'Collected from Pen',
            self::SaleOut => 'Sold',
            self::ReturnIn => 'Returned from Customer',
            self::DamagedWriteoff => 'Broken / Damaged in Store',
            self::Adjustment => 'Stock Correction',
        };
    }
}
