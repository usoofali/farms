<?php

namespace App\Enums;

enum FeedStage: string
{
    case ChickMash = 'chick_mash';
    case GrowerMash = 'grower_mash';
    case LayerMash = 'layer_mash';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::ChickMash => 'Chick Mash',
            self::GrowerMash => 'Grower Mash',
            self::LayerMash => 'Layer Mash',
            self::General => 'General Feed',
        };
    }
}
