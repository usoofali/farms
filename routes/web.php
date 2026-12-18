<?php

use App\Enums\PermissionName;
use App\Http\Controllers\ActiveFarmController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\ApprovalRequestController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DailyPenLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EggBookingController;
use App\Http\Controllers\EggProductionController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FarmController;
use App\Http\Controllers\FinancialAccountController;
use App\Http\Controllers\HealthRecordController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryTransferController;
use App\Http\Controllers\MortalityController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PenController;
use App\Http\Controllers\PoultryBatchController;
use App\Http\Controllers\ProcurementController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SystemSettingController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\VaccinationController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('active-farm', ActiveFarmController::class)->name('active-farm.switch');

    // In-App Notifications Inbox
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{notificationId}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    // Farms
    Route::get('farms', [FarmController::class, 'index'])
        ->middleware('permission:'.PermissionName::FarmsView->value)
        ->name('farms.index');
    Route::get('farms/create', [FarmController::class, 'create'])
        ->middleware('permission:'.PermissionName::FarmsCreate->value)
        ->name('farms.create');
    Route::post('farms', [FarmController::class, 'store'])
        ->middleware('permission:'.PermissionName::FarmsCreate->value)
        ->name('farms.store');
    Route::get('farms/{farm}', [FarmController::class, 'show'])
        ->middleware('permission:'.PermissionName::FarmsView->value)
        ->name('farms.show');
    Route::get('farms/{farm}/edit', [FarmController::class, 'edit'])
        ->middleware('permission:'.PermissionName::FarmsUpdate->value)
        ->name('farms.edit');
    Route::put('farms/{farm}', [FarmController::class, 'update'])
        ->middleware('permission:'.PermissionName::FarmsUpdate->value)
        ->name('farms.update');
    Route::delete('farms/{farm}', [FarmController::class, 'destroy'])
        ->middleware('permission:'.PermissionName::FarmsDelete->value)
        ->name('farms.destroy');

    // Pens
    Route::get('pens', [PenController::class, 'index'])
        ->middleware('permission:'.PermissionName::PensView->value)
        ->name('pens.index');
    Route::get('pens/create', [PenController::class, 'create'])
        ->middleware('permission:'.PermissionName::PensCreate->value)
        ->name('pens.create');
    Route::post('pens', [PenController::class, 'store'])
        ->middleware('permission:'.PermissionName::PensCreate->value)
        ->name('pens.store');
    Route::get('pens/{pen}/edit', [PenController::class, 'edit'])
        ->middleware('permission:'.PermissionName::PensUpdate->value)
        ->name('pens.edit');
    Route::put('pens/{pen}', [PenController::class, 'update'])
        ->middleware('permission:'.PermissionName::PensUpdate->value)
        ->name('pens.update');
    Route::delete('pens/{pen}', [PenController::class, 'destroy'])
        ->middleware('permission:'.PermissionName::PensDelete->value)
        ->name('pens.destroy');

    // Poultry Batches & Flock Lifecycle
    Route::get('batches', [PoultryBatchController::class, 'index'])
        ->middleware('permission:'.PermissionName::BatchesView->value)
        ->name('batches.index');
    Route::get('batches/create', [PoultryBatchController::class, 'create'])
        ->middleware('permission:'.PermissionName::BatchesCreate->value)
        ->name('batches.create');
    Route::post('batches', [PoultryBatchController::class, 'store'])
        ->middleware('permission:'.PermissionName::BatchesCreate->value)
        ->name('batches.store');
    Route::get('batches/{batch}', [PoultryBatchController::class, 'show'])
        ->middleware('permission:'.PermissionName::BatchesView->value)
        ->name('batches.show');
    Route::patch('batches/{batch}/stage', [PoultryBatchController::class, 'updateStage'])
        ->middleware('permission:'.PermissionName::BatchesUpdate->value)
        ->name('batches.update-stage');
    Route::post('batches/{batch}/brooding-logs', [PoultryBatchController::class, 'storeBroodingLog'])
        ->middleware('permission:'.PermissionName::BatchesUpdate->value)
        ->name('batches.brooding-logs.store');
    Route::post('batches/{batch}/transfer', [PoultryBatchController::class, 'transfer'])
        ->middleware('permission:'.PermissionName::BatchesTransfer->value)
        ->name('batches.transfer');
    Route::post('batches/{batch}/dispose', [PoultryBatchController::class, 'dispose'])
        ->middleware('permission:'.PermissionName::MortalityDispose->value)
        ->name('batches.dispose');
    Route::post('cycles/{cycle}/close', [PoultryBatchController::class, 'closeCycle'])
        ->middleware('permission:'.PermissionName::BatchesCloseCycle->value)
        ->name('cycles.close');

    // Mortality & Culling
    Route::get('mortality', [MortalityController::class, 'index'])
        ->middleware('permission:'.PermissionName::MortalityView->value)
        ->name('mortality.index');
    Route::post('mortality', [MortalityController::class, 'store'])
        ->middleware('permission:'.PermissionName::MortalityCreate->value)
        ->name('mortality.store');

    // Daily Pen Log
    Route::get('daily-log', [DailyPenLogController::class, 'create'])
        ->middleware('permission:'.PermissionName::DailyLogCreate->value)
        ->name('daily-log.create');
    Route::post('daily-log', [DailyPenLogController::class, 'store'])
        ->middleware('permission:'.PermissionName::DailyLogCreate->value)
        ->name('daily-log.store');

    // Egg Production & Store Stock
    Route::get('eggs', [EggProductionController::class, 'index'])
        ->middleware('permission:'.PermissionName::EggsView->value)
        ->name('eggs.index');
    Route::post('eggs/write-off', [EggProductionController::class, 'writeOff'])
        ->middleware('permission:'.PermissionName::EggsCorrect->value)
        ->name('eggs.write-off');

    // Feed & Inventory Store
    Route::get('inventory', [InventoryController::class, 'index'])
        ->middleware('permission:'.PermissionName::InventoryView->value)
        ->name('inventory.index');
    Route::post('inventory/items', [InventoryController::class, 'storeItem'])
        ->middleware('permission:'.PermissionName::InventoryManageItems->value)
        ->name('inventory.items.store');
    Route::post('inventory/transactions', [InventoryController::class, 'recordTransaction'])
        ->middleware('permission:'.PermissionName::InventoryReceive->value.'|'.PermissionName::InventoryIssue->value.'|'.PermissionName::InventoryAdjust->value)
        ->name('inventory.transactions.store');

    // Inter-Farm Stock Transfers
    Route::get('inventory/transfers', [InventoryTransferController::class, 'index'])
        ->middleware('permission:'.PermissionName::InventoryView->value)
        ->name('inventory.transfers.index');
    Route::post('inventory/transfers', [InventoryTransferController::class, 'dispatch'])
        ->middleware('permission:'.PermissionName::InventoryTransfer->value)
        ->name('inventory.transfers.dispatch');
    Route::post('inventory/transfers/{inventoryTransfer}/receive', [InventoryTransferController::class, 'receive'])
        ->middleware('permission:'.PermissionName::InventoryReceive->value)
        ->name('inventory.transfers.receive');

    // Vaccinations & Health Records
    Route::get('health/vaccinations', [VaccinationController::class, 'index'])
        ->middleware('permission:'.PermissionName::VaccinationsView->value)
        ->name('health.vaccinations.index');
    Route::post('health/vaccinations/schedules', [VaccinationController::class, 'storeSchedule'])
        ->middleware('permission:'.PermissionName::VaccinationsCreate->value)
        ->name('health.vaccinations.schedules.store');
    Route::post('health/vaccinations/{vaccinationRecord}/complete', [VaccinationController::class, 'complete'])
        ->middleware('permission:'.PermissionName::VaccinationsComplete->value)
        ->name('health.vaccinations.complete');

    Route::get('health/records', [HealthRecordController::class, 'index'])
        ->middleware('permission:'.PermissionName::HealthView->value)
        ->name('health.records.index');
    Route::post('health/records', [HealthRecordController::class, 'store'])
        ->middleware('permission:'.PermissionName::HealthCreate->value)
        ->name('health.records.store');

    // Customers & Suppliers
    Route::get('customers', [CustomerController::class, 'index'])
        ->middleware('permission:'.PermissionName::CustomersView->value)
        ->name('customers.index');
    Route::post('customers', [CustomerController::class, 'store'])
        ->middleware('permission:'.PermissionName::CustomersManage->value)
        ->name('customers.store');
    Route::put('customers/{customer}', [CustomerController::class, 'update'])
        ->middleware('permission:'.PermissionName::CustomersManage->value)
        ->name('customers.update');

    Route::get('suppliers', [SupplierController::class, 'index'])
        ->middleware('permission:'.PermissionName::SuppliersView->value)
        ->name('suppliers.index');
    Route::post('suppliers', [SupplierController::class, 'store'])
        ->middleware('permission:'.PermissionName::SuppliersManage->value)
        ->name('suppliers.store');
    Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('permission:'.PermissionName::SuppliersManage->value)
        ->name('suppliers.update');

    // Egg Bookings & Queue Forecast
    Route::get('bookings', [EggBookingController::class, 'index'])
        ->middleware('permission:'.PermissionName::BookingsView->value)
        ->name('bookings.index');
    Route::post('bookings/simulate', [EggBookingController::class, 'simulate'])
        ->middleware('permission:'.PermissionName::BookingsView->value.'|'.PermissionName::BookingsCreate->value)
        ->name('bookings.simulate');
    Route::post('bookings', [EggBookingController::class, 'store'])
        ->middleware('permission:'.PermissionName::BookingsCreate->value)
        ->name('bookings.store');
    Route::post('bookings/{eggBooking}/fulfill', [EggBookingController::class, 'fulfill'])
        ->middleware('permission:'.PermissionName::BookingsFulfill->value)
        ->name('bookings.fulfill');
    Route::post('bookings/reorder', [EggBookingController::class, 'reorder'])
        ->middleware('permission:'.PermissionName::BookingsReorder->value)
        ->name('bookings.reorder');
    Route::post('bookings/{eggBooking}/cancel', [EggBookingController::class, 'cancel'])
        ->middleware('permission:'.PermissionName::BookingsCancel->value)
        ->name('bookings.cancel');

    // Sales, Invoices & Payments
    Route::get('sales', [SaleController::class, 'index'])
        ->middleware('permission:'.PermissionName::SalesView->value)
        ->name('sales.index');
    Route::get('sales/create', [SaleController::class, 'create'])
        ->middleware('permission:'.PermissionName::SalesCreate->value)
        ->name('sales.create');
    Route::post('sales', [SaleController::class, 'store'])
        ->middleware('permission:'.PermissionName::SalesCreate->value)
        ->name('sales.store');
    Route::get('sales/{sale}', [SaleController::class, 'show'])
        ->middleware('permission:'.PermissionName::SalesView->value)
        ->name('sales.show');
    Route::post('sales/{sale}/payments', [SaleController::class, 'recordPayment'])
        ->middleware('permission:'.PermissionName::SalesPayment->value)
        ->name('sales.payments.store');
    Route::post('sales/{sale}/returns', [SaleController::class, 'processReturn'])
        ->middleware('permission:'.PermissionName::SalesReturn->value)
        ->name('sales.returns.store');
    Route::get('sales/{sale}/pdf', [SaleController::class, 'pdf'])
        ->middleware('permission:'.PermissionName::SalesView->value)
        ->name('sales.pdf');

    // Procurements & Supplier Payments
    Route::get('procurements', [ProcurementController::class, 'index'])
        ->middleware('permission:'.PermissionName::ProcurementsView->value)
        ->name('procurements.index');
    Route::post('procurements', [ProcurementController::class, 'store'])
        ->middleware('permission:'.PermissionName::ProcurementsCreate->value)
        ->name('procurements.store');
    Route::post('procurements/{procurement}/payments', [ProcurementController::class, 'recordPayment'])
        ->middleware('permission:'.PermissionName::ProcurementsPayment->value)
        ->name('procurements.payments.store');

    // Farm Costs / Expenses
    Route::get('expenses', [ExpenseController::class, 'index'])
        ->middleware('permission:'.PermissionName::ExpensesView->value)
        ->name('expenses.index');
    Route::post('expenses', [ExpenseController::class, 'store'])
        ->middleware('permission:'.PermissionName::ExpensesCreate->value)
        ->name('expenses.store');
    Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])
        ->middleware('permission:'.PermissionName::ExpensesDelete->value)
        ->name('expenses.destroy');

    // Cash & Bank Accounts
    Route::get('finance/accounts', [FinancialAccountController::class, 'index'])
        ->middleware('permission:'.PermissionName::AccountsView->value)
        ->name('finance.accounts.index');
    Route::post('finance/accounts', [FinancialAccountController::class, 'storeAccount'])
        ->middleware('permission:'.PermissionName::AccountsManage->value)
        ->name('finance.accounts.store');
    Route::post('finance/accounts/transactions', [FinancialAccountController::class, 'recordTransaction'])
        ->middleware('permission:'.PermissionName::AccountsTransact->value)
        ->name('finance.accounts.transactions.store');
    Route::post('finance/accounts/transfers', [FinancialAccountController::class, 'transfer'])
        ->middleware('permission:'.PermissionName::AccountsTransact->value)
        ->name('finance.accounts.transfers.store');

    // Operational Alerts & 4-Day Weather Advisories
    Route::get('alerts', [AlertController::class, 'index'])
        ->middleware('permission:'.PermissionName::AlertsView->value)
        ->name('alerts.index');
    Route::post('alerts/evaluate', [AlertController::class, 'evaluateNow'])
        ->middleware('permission:'.PermissionName::AlertsManage->value)
        ->name('alerts.evaluate');
    Route::post('alerts/weather/refresh', [AlertController::class, 'refreshWeather'])
        ->middleware('permission:'.PermissionName::AlertsManage->value)
        ->name('alerts.weather.refresh');
    Route::post('alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge'])
        ->middleware('permission:'.PermissionName::AlertsAcknowledge->value)
        ->name('alerts.acknowledge');
    Route::post('alerts/{alert}/resolve', [AlertController::class, 'resolve'])
        ->middleware('permission:'.PermissionName::AlertsManage->value)
        ->name('alerts.resolve');
    Route::put('alerts/rules/{alertRule}', [AlertController::class, 'updateRule'])
        ->middleware('permission:'.PermissionName::AlertsManage->value)
        ->name('alerts.rules.update');

    // Management Reports & Exports
    Route::get('reports', [ReportController::class, 'index'])
        ->middleware('permission:'.PermissionName::ReportsView->value)
        ->name('reports.index');
    Route::get('reports/export/csv', [ReportController::class, 'exportCsv'])
        ->middleware('permission:'.PermissionName::ReportsExport->value)
        ->name('reports.export.csv');
    Route::get('reports/export/pdf', [ReportController::class, 'exportPdf'])
        ->middleware('permission:'.PermissionName::ReportsExport->value)
        ->name('reports.export.pdf');

    // Administration: Users, Roles, Approvals, Audit Logs & Settings
    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::get('users', [UserManagementController::class, 'index'])
            ->middleware('permission:'.PermissionName::UsersView->value)
            ->name('users.index');
        Route::get('users/create', [UserManagementController::class, 'create'])
            ->middleware('permission:'.PermissionName::UsersCreate->value)
            ->name('users.create');
        Route::post('users', [UserManagementController::class, 'store'])
            ->middleware('permission:'.PermissionName::UsersCreate->value)
            ->name('users.store');
        Route::get('users/{user}/edit', [UserManagementController::class, 'edit'])
            ->middleware('permission:'.PermissionName::UsersUpdate->value)
            ->name('users.edit');
        Route::put('users/{user}', [UserManagementController::class, 'update'])
            ->middleware('permission:'.PermissionName::UsersUpdate->value)
            ->name('users.update');
        Route::post('users/{user}/toggle-active', [UserManagementController::class, 'toggleActive'])
            ->middleware('permission:'.PermissionName::UsersDeactivate->value)
            ->name('users.toggle-active');

        Route::get('roles', [RoleManagementController::class, 'index'])
            ->middleware('permission:'.PermissionName::RolesView->value)
            ->name('roles.index');
        Route::get('roles/create', [RoleManagementController::class, 'create'])
            ->middleware('permission:'.PermissionName::RolesCreate->value)
            ->name('roles.create');
        Route::post('roles', [RoleManagementController::class, 'store'])
            ->middleware('permission:'.PermissionName::RolesCreate->value)
            ->name('roles.store');
        Route::get('roles/{role}/edit', [RoleManagementController::class, 'edit'])
            ->middleware('permission:'.PermissionName::RolesUpdate->value)
            ->name('roles.edit');
        Route::put('roles/{role}', [RoleManagementController::class, 'update'])
            ->middleware('permission:'.PermissionName::RolesUpdate->value)
            ->name('roles.update');
        Route::delete('roles/{role}', [RoleManagementController::class, 'destroy'])
            ->middleware('permission:'.PermissionName::RolesDelete->value)
            ->name('roles.destroy');

        Route::get('approvals', [ApprovalRequestController::class, 'index'])
            ->middleware('permission:'.PermissionName::ApprovalsView->value)
            ->name('approvals.index');
        Route::post('approvals/{approvalRequest}/approve', [ApprovalRequestController::class, 'approve'])
            ->middleware('permission:'.PermissionName::ApprovalsReview->value)
            ->name('approvals.approve');
        Route::post('approvals/{approvalRequest}/reject', [ApprovalRequestController::class, 'reject'])
            ->middleware('permission:'.PermissionName::ApprovalsReview->value)
            ->name('approvals.reject');

        Route::get('audit-logs', [AuditLogController::class, 'index'])
            ->middleware('permission:'.PermissionName::AuditLogsView->value)
            ->name('audit-logs.index');

        Route::get('settings', [SystemSettingController::class, 'index'])
            ->middleware('permission:'.PermissionName::SettingsManage->value)
            ->name('settings.index');
        Route::put('settings', [SystemSettingController::class, 'update'])
            ->middleware('permission:'.PermissionName::SettingsManage->value)
            ->name('settings.update');
    });
});

require __DIR__.'/settings.php';
