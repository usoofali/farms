<?php

namespace App\Enums;

enum BookingDepositType: string
{
    case Deposit = 'deposit';
    case AppliedToSale = 'applied_to_sale';
    case Refund = 'refund';

    public function label(): string
    {
        return match ($this) {
            self::Deposit => 'Advance Paid',
            self::AppliedToSale => 'Used on Invoice',
            self::Refund => 'Refunded',
        };
    }
}
