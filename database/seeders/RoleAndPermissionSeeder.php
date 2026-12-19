<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Seed all PFIMS permissions and baseline roles.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionName::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $rolePermissions = [
            UserRole::SystemAdmin->value => array_map(
                static fn (PermissionName $permission): string => $permission->value,
                PermissionName::cases(),
            ),
            UserRole::Management->value => [
                PermissionName::FarmsView->value,
                PermissionName::FarmsViewAll->value,
                PermissionName::PensView->value,
                PermissionName::UsersView->value,
                PermissionName::RolesView->value,
                PermissionName::ApprovalsView->value,
                PermissionName::ApprovalsReview->value,
                PermissionName::AuditLogsView->value,
                PermissionName::BatchesView->value,
                PermissionName::MortalityView->value,
                PermissionName::InventoryView->value,
                PermissionName::SuppliersView->value,
                PermissionName::ProcurementsView->value,
                PermissionName::VaccinationsView->value,
                PermissionName::HealthView->value,
                PermissionName::EggsView->value,
                PermissionName::BookingsView->value,
                PermissionName::CustomersView->value,
                PermissionName::SalesView->value,
                PermissionName::ExpensesView->value,
                PermissionName::AccountsView->value,
                PermissionName::AlertsView->value,
                PermissionName::AlertsAcknowledge->value,
                PermissionName::AlertsManage->value,
                PermissionName::ReportsView->value,
                PermissionName::ReportsViewFinancial->value,
                PermissionName::ReportsExport->value,
            ],
            UserRole::FarmManager->value => [
                PermissionName::FarmsView->value,
                PermissionName::PensView->value,
                PermissionName::PensCreate->value,
                PermissionName::PensUpdate->value,
                PermissionName::PensOverrideCapacity->value,
                PermissionName::ApprovalsView->value,
                PermissionName::ApprovalsReview->value,
                PermissionName::AuditLogsView->value,
                PermissionName::BatchesView->value,
                PermissionName::BatchesCreate->value,
                PermissionName::BatchesUpdate->value,
                PermissionName::BatchesTransfer->value,
                PermissionName::BatchesCloseCycle->value,
                PermissionName::MortalityView->value,
                PermissionName::MortalityCreate->value,
                PermissionName::MortalityDispose->value,
                PermissionName::InventoryView->value,
                PermissionName::InventoryManageItems->value,
                PermissionName::InventoryReceive->value,
                PermissionName::InventoryIssue->value,
                PermissionName::InventoryTransfer->value,
                PermissionName::InventoryAdjust->value,
                PermissionName::SuppliersView->value,
                PermissionName::SuppliersManage->value,
                PermissionName::ProcurementsView->value,
                PermissionName::ProcurementsCreate->value,
                PermissionName::ProcurementsPayment->value,
                PermissionName::VaccinationsView->value,
                PermissionName::VaccinationsCreate->value,
                PermissionName::VaccinationsComplete->value,
                PermissionName::HealthView->value,
                PermissionName::HealthCreate->value,
                PermissionName::DailyLogCreate->value,
                PermissionName::EggsView->value,
                PermissionName::EggsCorrect->value,
                PermissionName::BookingsView->value,
                PermissionName::BookingsCreate->value,
                PermissionName::BookingsFulfill->value,
                PermissionName::BookingsReorder->value,
                PermissionName::BookingsCancel->value,
                PermissionName::BookingsOverrideReservation->value,
                PermissionName::CustomersView->value,
                PermissionName::CustomersManage->value,
                PermissionName::SalesView->value,
                PermissionName::SalesCreate->value,
                PermissionName::SalesPayment->value,
                PermissionName::SalesReturn->value,
                PermissionName::ExpensesView->value,
                PermissionName::ExpensesCreate->value,
                PermissionName::AccountsView->value,
                PermissionName::AccountsManage->value,
                PermissionName::AccountsTransact->value,
                PermissionName::AlertsView->value,
                PermissionName::AlertsAcknowledge->value,
                PermissionName::AlertsManage->value,
                PermissionName::ReportsView->value,
                PermissionName::ReportsViewFinancial->value,
                PermissionName::ReportsExport->value,
            ],
            UserRole::FarmSupervisor->value => [
                PermissionName::FarmsView->value,
                PermissionName::PensView->value,
                PermissionName::PensOverrideCapacity->value,
                PermissionName::ApprovalsView->value,
                PermissionName::ApprovalsReview->value,
                PermissionName::BatchesView->value,
                PermissionName::BatchesTransfer->value,
                PermissionName::MortalityView->value,
                PermissionName::MortalityCreate->value,
                PermissionName::InventoryView->value,
                PermissionName::InventoryIssue->value,
                PermissionName::VaccinationsView->value,
                PermissionName::VaccinationsComplete->value,
                PermissionName::HealthView->value,
                PermissionName::HealthCreate->value,
                PermissionName::DailyLogCreate->value,
                PermissionName::EggsView->value,
                PermissionName::BookingsView->value,
                PermissionName::AlertsView->value,
                PermissionName::AlertsAcknowledge->value,
                PermissionName::ReportsView->value,
            ],
            UserRole::FarmWorker->value => [
                PermissionName::FarmsView->value,
                PermissionName::PensView->value,
                PermissionName::BatchesView->value,
                PermissionName::MortalityView->value,
                PermissionName::MortalityCreate->value,
                PermissionName::InventoryView->value,
                PermissionName::InventoryIssue->value,
                PermissionName::VaccinationsView->value,
                PermissionName::VaccinationsComplete->value,
                PermissionName::HealthView->value,
                PermissionName::HealthCreate->value,
                PermissionName::DailyLogCreate->value,
                PermissionName::EggsView->value,
                PermissionName::AlertsView->value,
            ],
            UserRole::InventoryOfficer->value => [
                PermissionName::FarmsView->value,
                PermissionName::PensView->value,
                PermissionName::InventoryView->value,
                PermissionName::InventoryManageItems->value,
                PermissionName::InventoryReceive->value,
                PermissionName::InventoryIssue->value,
                PermissionName::InventoryTransfer->value,
                PermissionName::SuppliersView->value,
                PermissionName::SuppliersManage->value,
                PermissionName::ProcurementsView->value,
                PermissionName::ProcurementsCreate->value,
                PermissionName::ProcurementsPayment->value,
                PermissionName::EggsView->value,
                PermissionName::AlertsView->value,
                PermissionName::ReportsView->value,
            ],
            UserRole::SalesFinanceOfficer->value => [
                PermissionName::FarmsView->value,
                PermissionName::EggsView->value,
                PermissionName::BookingsView->value,
                PermissionName::BookingsCreate->value,
                PermissionName::BookingsFulfill->value,
                PermissionName::CustomersView->value,
                PermissionName::CustomersManage->value,
                PermissionName::SalesView->value,
                PermissionName::SalesCreate->value,
                PermissionName::SalesPayment->value,
                PermissionName::ExpensesView->value,
                PermissionName::ExpensesCreate->value,
                PermissionName::AccountsView->value,
                PermissionName::AccountsManage->value,
                PermissionName::AccountsTransact->value,
                PermissionName::ReportsView->value,
                PermissionName::ReportsViewFinancial->value,
                PermissionName::ReportsExport->value,
            ],
        ];

        foreach ($rolePermissions as $roleName => $permissions) {
            /** @var Role $role */
            $role = Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            }
        }

        if (! app()->isProduction()) {
            Permission::query()
                ->where('guard_name', 'web')
                ->whereNotIn('name', array_map(
                    static fn (PermissionName $permission): string => $permission->value,
                    PermissionName::cases(),
                ))
                ->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
