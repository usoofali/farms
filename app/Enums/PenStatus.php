<?php

namespace App\Enums;

enum PenStatus: string
{
    case Active = 'active';
    case UnderDevelopment = 'under_development';
    case Cleaning = 'cleaning';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::UnderDevelopment => 'Under Development',
            self::Cleaning => 'Cleaning / Prep',
            self::Inactive => 'Inactive',
        };
    }
}
