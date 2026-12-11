<?php

namespace App\Enums;

enum ProductionCycleStatus: string
{
    case Active = 'active';
    case Closing = 'closing';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Closing => 'Closing',
            self::Closed => 'Closed',
        };
    }
}
