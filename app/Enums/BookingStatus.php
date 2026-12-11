<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Queued = 'queued';
    case PartiallyFulfilled = 'partially_fulfilled';
    case Fulfilled = 'fulfilled';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Waiting in Line',
            self::PartiallyFulfilled => 'Partly Collected',
            self::Fulfilled => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
