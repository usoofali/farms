<?php

namespace App\Enums;

enum PenType: string
{
    case Brooding = 'brooding';
    case Layer = 'layer';
    case Grower = 'grower';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Brooding => 'Brooding',
            self::Layer => 'Layer',
            self::Grower => 'Grower',
            self::General => 'General',
        };
    }
}
