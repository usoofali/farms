<?php

namespace App\Enums;

enum InventoryTransactionType: string
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Consumption = 'consumption';
    case Return = 'return';
    case Wastage = 'wastage';
    case Adjustment = 'adjustment';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Stock Received',
            self::Issue => 'Given to Pen',
            self::Consumption => 'Feed Eaten',
            self::Return => 'Returned to Store',
            self::Wastage => 'Spoiled / Lost',
            self::Adjustment => 'Stock Correction',
            self::TransferOut => 'Sent to Another Farm',
            self::TransferIn => 'Received from Farm',
        };
    }

    public function isAddition(): bool
    {
        return in_array($this, [self::Receipt, self::Return, self::TransferIn], true);
    }
}
