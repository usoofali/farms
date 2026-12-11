<?php

namespace App\Enums;

enum AllocationStatus: string
{
    case Active = 'active';
    case TransferredOut = 'transferred_out';
    case Disposed = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::TransferredOut => 'Transferred Out',
            self::Disposed => 'Disposed',
        };
    }
}
