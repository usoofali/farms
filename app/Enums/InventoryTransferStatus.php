<?php

namespace App\Enums;

enum InventoryTransferStatus: string
{
    case Dispatched = 'dispatched';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Dispatched => 'On the Way',
            self::PartiallyReceived => 'Partly Received',
            self::Received => 'Received',
            self::Cancelled => 'Cancelled',
        };
    }
}
