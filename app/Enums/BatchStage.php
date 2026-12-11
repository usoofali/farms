<?php

namespace App\Enums;

enum BatchStage: string
{
    case Brooding = 'brooding';
    case Growing = 'growing';
    case Laying = 'laying';
    case Declining = 'declining';
    case Disposed = 'disposed';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Brooding => 'Brooding',
            self::Growing => 'Growing',
            self::Laying => 'Laying',
            self::Declining => 'Declining Production',
            self::Disposed => 'Disposed',
            self::Closed => 'Closed',
        };
    }
}
