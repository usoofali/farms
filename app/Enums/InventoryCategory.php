<?php

namespace App\Enums;

enum InventoryCategory: string
{
    case Feed = 'feed';
    case Vaccine = 'vaccine';
    case Medication = 'medication';
    case Packaging = 'packaging';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Feed => 'Feed',
            self::Vaccine => 'Vaccine',
            self::Medication => 'Drugs & Vitamins',
            self::Packaging => 'Crates & Packaging',
            self::Other => 'Other Supplies',
        };
    }
}
