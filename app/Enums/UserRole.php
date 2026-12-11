<?php

namespace App\Enums;

enum UserRole: string
{
    case SystemAdmin = 'system-admin';
    case Management = 'management';
    case FarmManager = 'farm-manager';
    case FarmSupervisor = 'farm-supervisor';
    case FarmWorker = 'farm-worker';
    case InventoryOfficer = 'inventory-officer';
    case SalesFinanceOfficer = 'sales-finance-officer';

    public function label(): string
    {
        return match ($this) {
            self::SystemAdmin => 'System Administrator',
            self::Management => 'Management / Executive',
            self::FarmManager => 'Farm Manager',
            self::FarmSupervisor => 'Farm Supervisor',
            self::FarmWorker => 'Farm Worker / Data Entry',
            self::InventoryOfficer => 'Inventory & Store Officer',
            self::SalesFinanceOfficer => 'Sales & Finance Officer',
        };
    }
}
