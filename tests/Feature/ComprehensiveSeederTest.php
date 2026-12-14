<?php

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\BatchTransfer;
use App\Models\BroodingLog;
use App\Models\Customer;
use App\Models\EggBooking;
use App\Models\EggBookingDeposit;
use App\Models\EggBookingFulfillment;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\EggStockMovement;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Farm;
use App\Models\FarmWeatherForecast;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\FlockAllocation;
use App\Models\FlockDisposal;
use App\Models\HealthRecord;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferItem;
use App\Models\MortalityRecord;
use App\Models\Pen;
use App\Models\PoultryBatch;
use App\Models\Procurement;
use App\Models\ProcurementItem;
use App\Models\ProcurementPayment;
use App\Models\ProductionCycle;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Models\VaccinationSchedule;
use App\Services\FlockPopulationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

test('comprehensive database seeder populates every model idempotently with zero population drift', function (): void {
    $this->seed(DatabaseSeeder::class);

    $models = [
        Alert::class,
        AlertRule::class,
        ApprovalRequest::class,
        AuditLog::class,
        BatchTransfer::class,
        BroodingLog::class,
        Customer::class,
        EggBooking::class,
        EggBookingDeposit::class,
        EggBookingFulfillment::class,
        EggGrade::class,
        EggProduction::class,
        EggStockMovement::class,
        Expense::class,
        ExpenseCategory::class,
        Farm::class,
        FarmWeatherForecast::class,
        FinancialAccount::class,
        FinancialTransaction::class,
        FlockAllocation::class,
        FlockDisposal::class,
        HealthRecord::class,
        InventoryItem::class,
        InventoryTransaction::class,
        InventoryTransfer::class,
        InventoryTransferItem::class,
        MortalityRecord::class,
        Pen::class,
        PoultryBatch::class,
        Procurement::class,
        ProcurementItem::class,
        ProcurementPayment::class,
        ProductionCycle::class,
        Sale::class,
        SaleItem::class,
        SalePayment::class,
        SaleReturn::class,
        Supplier::class,
        SystemSetting::class,
        User::class,
        VaccinationRecord::class,
        VaccinationSchedule::class,
    ];

    foreach ($models as $modelClass) {
        expect($modelClass::query()->count())->toBeGreaterThan(0, "Expected {$modelClass} to be seeded.");
    }

    expect(DB::table('notifications')->count())->toBeGreaterThan(0);

    $reconcile = app(FlockPopulationService::class)->reconcileAll();
    expect($reconcile['batches_fixed'])->toBe(0)
        ->and($reconcile['pens_fixed'])->toBe(0);

    $batchCountBefore = PoultryBatch::query()->count();
    $saleCountBefore = Sale::query()->count();

    // Second run must remain idempotent
    $this->seed(DatabaseSeeder::class);

    expect(PoultryBatch::query()->count())->toBe($batchCountBefore)
        ->and(Sale::query()->count())->toBe($saleCountBefore);
});
