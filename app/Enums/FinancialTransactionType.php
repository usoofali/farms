<?php

namespace App\Enums;

enum FinancialTransactionType: string
{
    case Inflow = 'inflow';
    case Outflow = 'outflow';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case OpeningBalance = 'opening_balance';

    public function label(): string
    {
        return match ($this) {
            self::Inflow => 'Money In',
            self::Outflow => 'Money Out',
            self::TransferIn => 'Transfer In',
            self::TransferOut => 'Transfer Out',
            self::OpeningBalance => 'Starting Balance',
        };
    }

    public function isCredit(): bool
    {
        return in_array($this, [self::Inflow, self::TransferIn, self::OpeningBalance], true);
    }
}
