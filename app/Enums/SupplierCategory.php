<?php

namespace App\Enums;

enum SupplierCategory: string
{
    case Chicks = 'chicks';
    case Feed = 'feed';
    case VaccinesMeds = 'vaccines_meds';
    case Packaging = 'packaging';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Chicks => 'Day-Old Chicks / Pullets',
            self::Feed => 'Feed & Ingredients',
            self::VaccinesMeds => 'Vaccines & Medications',
            self::Packaging => 'Crates & Packaging',
            self::General => 'General Supplies',
        };
    }
}
