<?php

namespace App\Enums;

enum FinancialAccountType: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case MobileMoney = 'mobile_money';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash in Hand',
            self::Bank => 'Bank Account',
            self::MobileMoney => 'Mobile Money / POS',
        };
    }
}
