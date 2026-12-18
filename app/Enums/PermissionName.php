<?php

namespace App\Enums;

enum PermissionName: string
{
    // Farms
    case FarmsView = 'farms.view';
    case FarmsViewAll = 'farms.view-all';
    case FarmsCreate = 'farms.create';
    case FarmsUpdate = 'farms.update';
    case FarmsDelete = 'farms.delete';

    // Pens
    case PensView = 'pens.view';
    case PensCreate = 'pens.create';
    case PensUpdate = 'pens.update';
    case PensDelete = 'pens.delete';
    case PensOverrideCapacity = 'pens.override-capacity';

    // Users
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDeactivate = 'users.deactivate';

    // Roles & Permissions
    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesUpdate = 'roles.update';
    case RolesDelete = 'roles.delete';

    // Approvals & Audit Logs & Settings
    case ApprovalsView = 'approvals.view';
    case ApprovalsReview = 'approvals.review';
    case AuditLogsView = 'audit-logs.view';
    case SettingsManage = 'settings.manage';

    // Phase 2: Batches, Transfers, Mortality, Cycles
    case BatchesView = 'batches.view';
    case BatchesCreate = 'batches.create';
    case BatchesUpdate = 'batches.update';
    case BatchesTransfer = 'batches.transfer';
    case BatchesCloseCycle = 'batches.close-cycle';
    case MortalityView = 'mortality.view';
    case MortalityCreate = 'mortality.create';
    case MortalityDispose = 'mortality.dispose';

    // Phase 3: Inventory, Procurement, Vaccinations & Health
    case InventoryView = 'inventory.view';
    case InventoryManageItems = 'inventory.manage-items';
    case InventoryReceive = 'inventory.receive';
    case InventoryIssue = 'inventory.issue';
    case InventoryTransfer = 'inventory.transfer';
    case InventoryAdjust = 'inventory.adjust';
    case SuppliersView = 'suppliers.view';
    case SuppliersManage = 'suppliers.manage';
    case ProcurementsView = 'procurements.view';
    case ProcurementsCreate = 'procurements.create';
    case ProcurementsPayment = 'procurements.payment';
    case VaccinationsView = 'vaccinations.view';
    case VaccinationsCreate = 'vaccinations.create';
    case VaccinationsComplete = 'vaccinations.complete';
    case HealthView = 'health.view';
    case HealthCreate = 'health.create';

    // Phase 4: Daily Pen Log, Eggs, Bookings, Sales, Customers & Expenses
    case DailyLogCreate = 'daily-log.create';
    case EggsView = 'eggs.view';
    case EggsCorrect = 'eggs.correct';
    case BookingsView = 'bookings.view';
    case BookingsCreate = 'bookings.create';
    case BookingsFulfill = 'bookings.fulfill';
    case BookingsReorder = 'bookings.reorder';
    case BookingsCancel = 'bookings.cancel';
    case BookingsOverrideReservation = 'bookings.override-reservation';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case SalesView = 'sales.view';
    case SalesCreate = 'sales.create';
    case SalesPayment = 'sales.payment';
    case SalesReturn = 'sales.return';
    case ExpensesView = 'expenses.view';
    case ExpensesCreate = 'expenses.create';
    case ExpensesDelete = 'expenses.delete';
    case AccountsView = 'accounts.view';
    case AccountsManage = 'accounts.manage';
    case AccountsTransact = 'accounts.transact';

    // Phase 5: Alerts & Reports
    case AlertsView = 'alerts.view';
    case AlertsAcknowledge = 'alerts.acknowledge';
    case AlertsManage = 'alerts.manage';
    case ReportsView = 'reports.view';
    case ReportsViewFinancial = 'reports.view-financial';
    case ReportsExport = 'reports.export';

    public function module(): string
    {
        return match ($this) {
            self::FarmsView, self::FarmsViewAll, self::FarmsCreate, self::FarmsUpdate, self::FarmsDelete => 'Farms',
            self::PensView, self::PensCreate, self::PensUpdate, self::PensDelete, self::PensOverrideCapacity => 'Pens',
            self::UsersView, self::UsersCreate, self::UsersUpdate, self::UsersDeactivate => 'Users',
            self::RolesView, self::RolesCreate, self::RolesUpdate, self::RolesDelete => 'Roles & Permissions',
            self::ApprovalsView, self::ApprovalsReview, self::AuditLogsView, self::SettingsManage => 'Administration',
            self::BatchesView, self::BatchesCreate, self::BatchesUpdate, self::BatchesTransfer, self::BatchesCloseCycle, self::MortalityView, self::MortalityCreate, self::MortalityDispose => 'Flocks & Mortality',
            self::InventoryView, self::InventoryManageItems, self::InventoryReceive, self::InventoryIssue, self::InventoryTransfer, self::InventoryAdjust, self::SuppliersView, self::SuppliersManage, self::ProcurementsView, self::ProcurementsCreate, self::ProcurementsPayment => 'Inventory & Procurement',
            self::VaccinationsView, self::VaccinationsCreate, self::VaccinationsComplete, self::HealthView, self::HealthCreate => 'Vaccinations & Health',
            self::DailyLogCreate, self::EggsView, self::EggsCorrect => 'Daily Log & Eggs',
            self::BookingsView, self::BookingsCreate, self::BookingsFulfill, self::BookingsReorder, self::BookingsCancel, self::BookingsOverrideReservation => 'Egg Bookings',
            self::CustomersView, self::CustomersManage, self::SalesView, self::SalesCreate, self::SalesPayment, self::SalesReturn, self::ExpensesView, self::ExpensesCreate, self::ExpensesDelete, self::AccountsView, self::AccountsManage, self::AccountsTransact => 'Sales & Finance',
            self::AlertsView, self::AlertsAcknowledge, self::AlertsManage, self::ReportsView, self::ReportsViewFinancial, self::ReportsExport => 'Alerts & Reports',
        };
    }

    public function label(): string
    {
        return ucwords(str_replace(['.', '-'], [' — ', ' '], $this->value));
    }

    /**
     * Group all permissions by module for the Role & User Permission Matrix UI.
     *
     * @return array<string, list<array{name: string, label: string}>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::cases() as $permission) {
            $groups[$permission->module()][] = [
                'name' => $permission->value,
                'label' => $permission->label(),
            ];
        }

        return $groups;
    }
}
