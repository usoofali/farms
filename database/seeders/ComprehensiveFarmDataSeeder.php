<?php

namespace Database\Seeders;

use App\Enums\AlertSeverity;
use App\Enums\AlertStatus;
use App\Enums\AllocationStatus;
use App\Enums\ApprovalStatus;
use App\Enums\BatchStage;
use App\Enums\BookingDepositType;
use App\Enums\BookingScope;
use App\Enums\BookingStatus;
use App\Enums\CustomerType;
use App\Enums\DisposalMethod;
use App\Enums\EggStockMovementType;
use App\Enums\FeedStage;
use App\Enums\FinancialAccountType;
use App\Enums\FinancialTransactionType;
use App\Enums\HealthRecordType;
use App\Enums\InventoryCategory;
use App\Enums\InventoryTransactionType;
use App\Enums\InventoryTransferStatus;
use App\Enums\MortalityType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductionCycleStatus;
use App\Enums\SaleProductType;
use App\Enums\SaleReturnCondition;
use App\Enums\SaleStatus;
use App\Enums\SupplierCategory;
use App\Enums\UserRole;
use App\Enums\VaccinationStatus;
use App\Enums\WeatherStressLevel;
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
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Models\VaccinationSchedule;
use App\Notifications\SystemEventNotification;
use App\Services\EggBookingForecastService;
use App\Services\FlockPopulationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ComprehensiveFarmDataSeeder extends Seeder
{
    public function __construct(
        private FlockPopulationService $populationService,
        private EggBookingForecastService $forecastService,
    ) {}

    /**
     * Populate realistic, reconciled, idempotent operational & commercial data across every model.
     */
    public function run(): void
    {
        $gusau = Farm::query()->where('code', 'GUS')->first();
        $anka = Farm::query()->where('code', 'ANK')->first();

        if ($gusau === null || $anka === null) {
            return;
        }

        if (empty($gusau->phone)) {
            $gusau->update(['phone' => '+234 803 451 2201']);
        }
        if (empty($anka->phone)) {
            $anka->update(['phone' => '+234 806 729 4410']);
        }

        $users = $this->seedStaffUsers($gusau, $anka);

        if (PoultryBatch::query()->where('batch_code', 'GUS-2026-01')->exists()) {
            return;
        }

        $suppliers = $this->seedSuppliers();
        $customers = $this->seedCustomers();

        $flocks = $this->seedFlocks($gusau, $anka, $users, $suppliers, $customers);
        $this->seedVaccinationsAndHealth($gusau, $anka, $flocks, $users);
        $inventory = $this->seedInventoryAndTransfers($gusau, $anka, $flocks, $users);
        $this->seedEggProductionAndCommercial($gusau, $anka, $flocks, $customers, $suppliers, $inventory, $users);
        $this->seedFinanceWeatherAlertsAndLogs($gusau, $anka, $flocks, $inventory, $users);
    }

    /**
     * @return array<string, User>
     */
    private function seedStaffUsers(Farm $gusau, Farm $anka): array
    {
        $password = Hash::make('password');

        $definitions = [
            'admin' => [
                'name' => 'Anka System Admin',
                'email' => 'admin@ankafarms.test',
                'job_title' => 'System Administrator',
                'phone' => '08030000101',
                'role' => UserRole::SystemAdmin,
                'farms' => [$gusau->id => true, $anka->id => false],
            ],
            'director' => [
                'name' => 'Alhaji Sani Anka',
                'email' => 'director@ankafarms.test',
                'job_title' => 'Managing Director',
                'phone' => '08030000102',
                'role' => UserRole::Management,
                'farms' => [$gusau->id => true, $anka->id => false],
            ],
            'gusau_manager' => [
                'name' => 'Ibrahim Musa',
                'email' => 'gusau.manager@ankafarms.test',
                'job_title' => 'Gusau Farm Manager',
                'phone' => '08030000103',
                'role' => UserRole::FarmManager,
                'farms' => [$gusau->id => true],
            ],
            'anka_manager' => [
                'name' => 'Kabiru Bello',
                'email' => 'anka.manager@ankafarms.test',
                'job_title' => 'Anka Farm Manager',
                'phone' => '08030000104',
                'role' => UserRole::FarmManager,
                'farms' => [$anka->id => true],
            ],
            'supervisor' => [
                'name' => 'Yusuf Danladi',
                'email' => 'supervisor@ankafarms.test',
                'job_title' => 'Pen Supervisor',
                'phone' => '08030000105',
                'role' => UserRole::FarmSupervisor,
                'farms' => [$gusau->id => true, $anka->id => false],
            ],
            'inventory' => [
                'name' => 'Amina Lawal',
                'email' => 'storekeeper@ankafarms.test',
                'job_title' => 'Feed & Store Officer',
                'phone' => '08030000106',
                'role' => UserRole::InventoryOfficer,
                'farms' => [$gusau->id => true, $anka->id => false],
            ],
            'sales' => [
                'name' => 'Sadiq Abubakar',
                'email' => 'sales@ankafarms.test',
                'job_title' => 'Sales & Accounts Officer',
                'phone' => '08030000107',
                'role' => UserRole::SalesFinanceOfficer,
                'farms' => [$gusau->id => true, $anka->id => false],
            ],
            'gusau_worker' => [
                'name' => 'Haruna Garba',
                'email' => 'gusau.worker@ankafarms.test',
                'job_title' => 'Pen Attendant (Gusau)',
                'phone' => '08030000108',
                'role' => UserRole::FarmWorker,
                'farms' => [$gusau->id => true],
            ],
            'anka_worker' => [
                'name' => 'Bala Shehu',
                'email' => 'anka.worker@ankafarms.test',
                'job_title' => 'Pen Attendant (Anka)',
                'phone' => '08030000109',
                'role' => UserRole::FarmWorker,
                'farms' => [$anka->id => true],
            ],
        ];

        $seeded = [];
        foreach ($definitions as $key => $def) {
            /** @var User $user */
            $user = User::query()->firstOrCreate(
                ['email' => $def['email']],
                [
                    'name' => $def['name'],
                    'job_title' => $def['job_title'],
                    'phone' => $def['phone'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                    'password' => $password,
                    'last_login_at' => now()->subHours(random_int(1, 20)),
                ],
            );

            $user->syncRoles([$def['role']->value]);

            $pivotData = [];
            foreach ($def['farms'] as $farmId => $isPrimary) {
                $pivotData[$farmId] = ['is_primary' => $isPrimary];
            }
            $user->farms()->syncWithoutDetaching($pivotData);

            $seeded[$key] = $user;
        }

        return $seeded;
    }

    /**
     * @return array<string, Supplier>
     */
    private function seedSuppliers(): array
    {
        $rows = [
            'chicks' => [
                'name' => 'Zaria Golden Hatcheries Ltd',
                'contact_person' => 'Dr. Tunde Adeyemi',
                'phone' => '08023451001',
                'email' => 'sales@zariagoldenhatchery.example.com',
                'address' => 'Samaru Road, Zaria, Kaduna State',
                'category' => SupplierCategory::Chicks,
                'notes' => 'Primary supplier of vaccinated Isa Brown and Lohmann Brown day-old pullets.',
            ],
            'feed' => [
                'name' => 'Kaduna Agro Feed Mill',
                'contact_person' => 'Mallam Rabiu Usman',
                'phone' => '08034561002',
                'email' => 'orders@kadunaagrofeed.example.com',
                'address' => 'Kakuri Industrial Layout, Kaduna',
                'category' => SupplierCategory::Feed,
                'notes' => '25kg and 50kg Chick Mash, Grower Mash, and Layer Mash bags.',
            ],
            'vet' => [
                'name' => 'Arewa Vet & Biologics',
                'contact_person' => 'Pharm. Hauwa Garba',
                'phone' => '08055671003',
                'email' => 'vet@arewabiologics.example.com',
                'address' => 'Ahmadu Bello Way, Sokoto',
                'category' => SupplierCategory::VaccinesMeds,
                'notes' => 'Cold-chain vaccines, antibiotics, and poultry vitamins.',
            ],
            'packaging' => [
                'name' => 'Kano Crate & Packaging Co.',
                'contact_person' => 'Bashir Abdullahi',
                'phone' => '08076781004',
                'email' => null,
                'address' => 'Sharada Phase II, Kano',
                'category' => SupplierCategory::Packaging,
                'notes' => 'Reusable plastic 30-egg crates and paper trays.',
            ],
            'general' => [
                'name' => 'Gusau Farm Hardware Store',
                'contact_person' => 'Nuhu Aliyu',
                'phone' => '08097891005',
                'email' => null,
                'address' => 'Canteen Road, Gusau, Zamfara State',
                'category' => SupplierCategory::General,
                'notes' => 'Drinkers, feeders, charcoal pots, and pen maintenance tools.',
            ],
        ];

        $result = [];
        foreach ($rows as $key => $row) {
            /** @var Supplier $supplier */
            $supplier = Supplier::query()->firstOrCreate(
                ['name' => $row['name']],
                [...$row, 'is_active' => true],
            );
            $result[$key] = $supplier;
        }

        return $result;
    }

    /**
     * @return array<string, Customer>
     */
    private function seedCustomers(): array
    {
        $rows = [
            'depot_gusau' => [
                'name' => 'Alhaji Bello Egg Depot',
                'phone' => '08031112201',
                'email' => 'bello.depot@example.com',
                'address' => 'Tudun Wada Central Market, Gusau',
                'customer_type' => CustomerType::Wholesale,
                'credit_limit' => 800000,
                'notes' => 'Takes 150–300 crates weekly.',
            ],
            'distributor_sokoto' => [
                'name' => 'Sokoto Fresh Mart Distributors',
                'phone' => '08031112202',
                'email' => 'orders@sokotofresh.example.com',
                'address' => 'Old Market Road, Sokoto',
                'customer_type' => CustomerType::Distributor,
                'credit_limit' => 1200000,
                'notes' => 'Pooled pickup across Gusau or Anka depending on stock.',
            ],
            'bakery' => [
                'name' => 'Zamfara Royal Bakery',
                'phone' => '08031112203',
                'email' => 'bakery@zamfararoyal.example.com',
                'address' => 'Sokoto Bypass, Gusau',
                'customer_type' => CustomerType::Wholesale,
                'credit_limit' => 400000,
                'notes' => 'Prefers Large & Medium crates every Monday and Thursday.',
            ],
            'retail_anka' => [
                'name' => 'Hajia Zainab Provision Store',
                'phone' => '08031112204',
                'email' => 'zainab.store@example.com',
                'address' => 'Anka Town Market',
                'customer_type' => CustomerType::Retail,
                'credit_limit' => 150000,
                'notes' => 'Regular Anka buyer.',
            ],
            'spent_buyer' => [
                'name' => 'Katsina Live Bird Traders',
                'phone' => '08031112205',
                'email' => null,
                'address' => 'Central Abattoir Road, Katsina',
                'customer_type' => CustomerType::Wholesale,
                'credit_limit' => 500000,
                'notes' => 'Bulk buyer of spent laying hens.',
            ],
            'walkin' => [
                'name' => 'Daily Walk-In Customers',
                'phone' => '08031112206',
                'email' => null,
                'address' => 'Farm Gate Counter',
                'customer_type' => CustomerType::WalkIn,
                'credit_limit' => 0,
                'notes' => 'Cash / POS counter egg buyers.',
            ],
        ];

        $result = [];
        foreach ($rows as $key => $row) {
            /** @var Customer $customer */
            $customer = Customer::query()->firstOrCreate(
                ['name' => $row['name']],
                [...$row, 'is_active' => true],
            );
            $result[$key] = $customer;
        }

        return $result;
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, Supplier>  $suppliers
     * @param  array<string, Customer>  $customers
     * @return array<string, mixed>
     */
    private function seedFlocks(
        Farm $gusau,
        Farm $anka,
        array $users,
        array $suppliers,
        array $customers,
    ): array {
        /** @var Pen $gusauPen1 */
        $gusauPen1 = Pen::query()->where('farm_id', $gusau->id)->where('code', 'PEN-1')->firstOrFail();
        /** @var Pen $gusauPen2 */
        $gusauPen2 = Pen::query()->where('farm_id', $gusau->id)->where('code', 'PEN-2')->firstOrFail();
        /** @var Pen $ankaPen1 */
        $ankaPen1 = Pen::query()->where('farm_id', $anka->id)->where('code', 'PEN-1')->firstOrFail();

        $manager = $users['gusau_manager'];
        $ankaManager = $users['anka_manager'];
        $chickSupplier = $suppliers['chicks'];

        // Batch 1: Gusau Pen 1 (42 weeks old, Laying, 2400 -> 2380 live birds)
        $batch1Arrival = now()->subWeeks(42)->toDateString();
        /** @var PoultryBatch $batch1 */
        $batch1 = PoultryBatch::query()->create([
            'batch_code' => 'GUS-2026-01',
            'origin_farm_id' => $gusau->id,
            'supplier_id' => $chickSupplier->id,
            'breed' => 'Isa Brown',
            'hatch_date' => $batch1Arrival,
            'arrival_date' => $batch1Arrival,
            'ordered_quantity' => 2400,
            'initial_quantity' => 2400,
            'current_population' => 2380,
            'unit_cost' => 1150,
            'total_cost' => 2760000,
            'brooding_start_date' => $batch1Arrival,
            'expected_transfer_date' => now()->subWeeks(34)->toDateString(),
            'stage' => BatchStage::Laying,
            'arrival_notes' => 'Healthy day-old pullets, uniform weight.',
            'recorded_by' => $manager->id,
        ]);

        $cycle1 = ProductionCycle::query()->create([
            'cycle_code' => 'CYC-GUS-2026-01',
            'farm_id' => $gusau->id,
            'poultry_batch_id' => $batch1->id,
            'start_date' => $batch1Arrival,
            'laying_start_date' => now()->subWeeks(24)->toDateString(),
            'status' => ProductionCycleStatus::Active,
        ]);

        $alloc1 = FlockAllocation::query()->create([
            'poultry_batch_id' => $batch1->id,
            'production_cycle_id' => $cycle1->id,
            'farm_id' => $gusau->id,
            'pen_id' => $gusauPen1->id,
            'initial_quantity' => 2400,
            'current_population' => 2380,
            'allocated_at' => $batch1Arrival,
            'status' => AllocationStatus::Active,
        ]);

        BroodingLog::query()->create([
            'poultry_batch_id' => $batch1->id,
            'log_date' => now()->subWeeks(41)->toDateString(),
            'observation' => 'Chicks active, evenly spread under charcoal brooders.',
            'temperature_notes' => '33.5°C brooder floor',
            'recorded_by' => $manager->id,
        ]);

        MortalityRecord::query()->create([
            'farm_id' => $gusau->id,
            'pen_id' => $gusauPen1->id,
            'poultry_batch_id' => $batch1->id,
            'flock_allocation_id' => $alloc1->id,
            'record_date' => now()->subDays(10)->toDateString(),
            'type' => MortalityType::Mortality,
            'quantity' => 12,
            'reason' => 'Heat exhaustion during afternoon peak',
            'recorded_by' => $manager->id,
        ]);
        MortalityRecord::query()->create([
            'farm_id' => $gusau->id,
            'pen_id' => $gusauPen1->id,
            'poultry_batch_id' => $batch1->id,
            'flock_allocation_id' => $alloc1->id,
            'record_date' => now()->subDays(4)->toDateString(),
            'type' => MortalityType::Culling,
            'quantity' => 8,
            'reason' => 'Leg weakness / non-layers culled',
            'recorded_by' => $manager->id,
        ]);

        $this->populationService->syncProjections($batch1, [$gusauPen1->id]);

        // Batch 2: Gusau Pen 2 (88 weeks old, Declining old layers, 2000 -> 1710 live)
        $batch2Arrival = now()->subWeeks(88)->toDateString();
        /** @var PoultryBatch $batch2 */
        $batch2 = PoultryBatch::query()->create([
            'batch_code' => 'GUS-2025-02',
            'origin_farm_id' => $gusau->id,
            'supplier_id' => $chickSupplier->id,
            'breed' => 'Lohmann Brown',
            'hatch_date' => $batch2Arrival,
            'arrival_date' => $batch2Arrival,
            'ordered_quantity' => 2000,
            'initial_quantity' => 2000,
            'current_population' => 1710,
            'unit_cost' => 980,
            'total_cost' => 1960000,
            'brooding_start_date' => $batch2Arrival,
            'stage' => BatchStage::Declining,
            'arrival_notes' => 'Older laying flock approaching spent-layer replacement.',
            'recorded_by' => $manager->id,
        ]);

        $cycle2 = ProductionCycle::query()->create([
            'cycle_code' => 'CYC-GUS-2025-02',
            'farm_id' => $gusau->id,
            'poultry_batch_id' => $batch2->id,
            'start_date' => $batch2Arrival,
            'laying_start_date' => now()->subWeeks(69)->toDateString(),
            'status' => ProductionCycleStatus::Active,
        ]);

        $alloc2 = FlockAllocation::query()->create([
            'poultry_batch_id' => $batch2->id,
            'production_cycle_id' => $cycle2->id,
            'farm_id' => $gusau->id,
            'pen_id' => $gusauPen2->id,
            'initial_quantity' => 2000,
            'current_population' => 1710,
            'allocated_at' => $batch2Arrival,
            'status' => AllocationStatus::Active,
        ]);

        MortalityRecord::query()->create([
            'farm_id' => $gusau->id,
            'pen_id' => $gusauPen2->id,
            'poultry_batch_id' => $batch2->id,
            'flock_allocation_id' => $alloc2->id,
            'record_date' => now()->subDays(12)->toDateString(),
            'type' => MortalityType::Mortality,
            'quantity' => 40,
            'reason' => 'Age-related attrition',
            'recorded_by' => $manager->id,
        ]);

        FlockDisposal::query()->create([
            'farm_id' => $gusau->id,
            'pen_id' => $gusauPen2->id,
            'poultry_batch_id' => $batch2->id,
            'flock_allocation_id' => $alloc2->id,
            'disposal_date' => now()->subDays(6)->toDateString(),
            'method' => DisposalMethod::SpentLayerSale,
            'quantity' => 250,
            'unit_price' => 3800,
            'total_amount' => 950000,
            'customer_id' => $customers['spent_buyer']->id,
            'reason' => 'First partial batch of old layers sold to reduce feed load.',
            'recorded_by' => $manager->id,
            'approved_by' => $users['director']->id,
        ]);

        $this->populationService->syncProjections($batch2, [$gusauPen2->id]);

        // Batch 3: Brooded at Gusau, transferred to Anka Pen 1 via BatchTransfer (1800 -> 1775 live)
        $batch3Arrival = now()->subWeeks(28)->toDateString();
        /** @var PoultryBatch $batch3 */
        $batch3 = PoultryBatch::query()->create([
            'batch_code' => 'ANK-2026-01',
            'origin_farm_id' => $gusau->id,
            'supplier_id' => $chickSupplier->id,
            'breed' => 'Hy-Line Brown',
            'hatch_date' => $batch3Arrival,
            'arrival_date' => $batch3Arrival,
            'ordered_quantity' => 1800,
            'initial_quantity' => 1800,
            'current_population' => 1775,
            'unit_cost' => 1200,
            'total_cost' => 2160000,
            'brooding_start_date' => $batch3Arrival,
            'expected_transfer_date' => now()->subWeeks(20)->toDateString(),
            'stage' => BatchStage::Laying,
            'arrival_notes' => 'Brooded at Gusau, moved to Anka Pen 1 at point of lay.',
            'recorded_by' => $manager->id,
        ]);

        $cycle3 = ProductionCycle::query()->create([
            'cycle_code' => 'CYC-ANK-2026-01',
            'farm_id' => $anka->id,
            'poultry_batch_id' => $batch3->id,
            'start_date' => $batch3Arrival,
            'laying_start_date' => now()->subWeeks(9)->toDateString(),
            'status' => ProductionCycleStatus::Active,
        ]);

        $alloc3GusauBrood = FlockAllocation::query()->create([
            'poultry_batch_id' => $batch3->id,
            'production_cycle_id' => $cycle3->id,
            'farm_id' => $gusau->id,
            'pen_id' => null,
            'initial_quantity' => 1800,
            'current_population' => 0,
            'allocated_at' => $batch3Arrival,
            'status' => AllocationStatus::TransferredOut,
        ]);

        BroodingLog::query()->create([
            'poultry_batch_id' => $batch3->id,
            'log_date' => now()->subWeeks(27)->toDateString(),
            'observation' => 'Good feed intake and water consumption in week 2.',
            'temperature_notes' => '31.0°C brooder floor',
            'recorded_by' => $manager->id,
        ]);

        $alloc3Anka = FlockAllocation::query()->create([
            'poultry_batch_id' => $batch3->id,
            'production_cycle_id' => $cycle3->id,
            'farm_id' => $anka->id,
            'pen_id' => $ankaPen1->id,
            'initial_quantity' => 1785,
            'current_population' => 1775,
            'allocated_at' => now()->subWeeks(20)->toDateString(),
            'status' => AllocationStatus::Active,
        ]);

        BatchTransfer::query()->create([
            'poultry_batch_id' => $batch3->id,
            'from_allocation_id' => $alloc3GusauBrood->id,
            'to_allocation_id' => $alloc3Anka->id,
            'from_farm_id' => $gusau->id,
            'from_pen_id' => null,
            'to_farm_id' => $anka->id,
            'to_pen_id' => $ankaPen1->id,
            'transfer_date' => now()->subWeeks(20)->toDateString(),
            'quantity' => 1785,
            'capacity_override' => false,
            'approved_by' => $users['director']->id,
            'recorded_by' => $ankaManager->id,
            'notes' => 'Point-of-lay growers transferred safely in crates from Gusau brooder house to Anka Pen 1.',
        ]);

        MortalityRecord::query()->create([
            'farm_id' => $gusau->id,
            'pen_id' => null,
            'poultry_batch_id' => $batch3->id,
            'flock_allocation_id' => $alloc3GusauBrood->id,
            'record_date' => now()->subWeeks(24)->toDateString(),
            'type' => MortalityType::Mortality,
            'quantity' => 15,
            'reason' => 'Early brooding mortality',
            'recorded_by' => $manager->id,
        ]);
        MortalityRecord::query()->create([
            'farm_id' => $anka->id,
            'pen_id' => $ankaPen1->id,
            'poultry_batch_id' => $batch3->id,
            'flock_allocation_id' => $alloc3Anka->id,
            'record_date' => now()->subDays(3)->toDateString(),
            'type' => MortalityType::Mortality,
            'quantity' => 10,
            'reason' => 'Prolapse / heat stress',
            'recorded_by' => $ankaManager->id,
        ]);

        $this->populationService->syncProjections($batch3, [$ankaPen1->id]);

        // Batch 4: Closed historic cycle (0 remaining birds)
        $batch4Arrival = now()->subWeeks(130)->toDateString();
        /** @var PoultryBatch $batch4 */
        $batch4 = PoultryBatch::query()->create([
            'batch_code' => 'GUS-2024-03',
            'origin_farm_id' => $gusau->id,
            'supplier_id' => $chickSupplier->id,
            'breed' => 'Isa Brown',
            'hatch_date' => $batch4Arrival,
            'arrival_date' => $batch4Arrival,
            'ordered_quantity' => 1500,
            'initial_quantity' => 1500,
            'current_population' => 0,
            'unit_cost' => 850,
            'total_cost' => 1275000,
            'brooding_start_date' => $batch4Arrival,
            'stage' => BatchStage::Closed,
            'arrival_notes' => 'Completed 2024–2026 commercial laying cycle.',
            'recorded_by' => $manager->id,
        ]);

        $cycle4 = ProductionCycle::query()->create([
            'cycle_code' => 'CYC-GUS-2024-03',
            'farm_id' => $gusau->id,
            'poultry_batch_id' => $batch4->id,
            'start_date' => $batch4Arrival,
            'laying_start_date' => now()->subWeeks(110)->toDateString(),
            'end_date' => now()->subMonths(2)->toDateString(),
            'status' => ProductionCycleStatus::Closed,
            'closure_notes' => 'All spent layers sold off and pen disinfected.',
            'closed_by' => $manager->id,
            'closed_at' => now()->subMonths(2),
        ]);

        $alloc4 = FlockAllocation::query()->create([
            'poultry_batch_id' => $batch4->id,
            'production_cycle_id' => $cycle4->id,
            'farm_id' => $gusau->id,
            'pen_id' => $gusauPen1->id,
            'initial_quantity' => 1500,
            'current_population' => 0,
            'allocated_at' => $batch4Arrival,
            'status' => AllocationStatus::Disposed,
        ]);

        FlockDisposal::query()->create([
            'farm_id' => $gusau->id,
            'pen_id' => $gusauPen1->id,
            'poultry_batch_id' => $batch4->id,
            'flock_allocation_id' => $alloc4->id,
            'disposal_date' => now()->subMonths(2)->toDateString(),
            'method' => DisposalMethod::SpentLayerSale,
            'quantity' => 1500,
            'unit_price' => 3500,
            'total_amount' => 5250000,
            'customer_id' => $customers['spent_buyer']->id,
            'reason' => 'Full end-of-cycle spent layer clearance',
            'recorded_by' => $manager->id,
            'approved_by' => $users['director']->id,
        ]);

        $this->populationService->syncProjections($batch4, [$gusauPen1->id]);

        return [
            'gusau_pen1' => $gusauPen1,
            'gusau_pen2' => $gusauPen2,
            'anka_pen1' => $ankaPen1,
            'batch1' => $batch1,
            'alloc1' => $alloc1,
            'batch2' => $batch2,
            'alloc2' => $alloc2,
            'batch3' => $batch3,
            'alloc3' => $alloc3Anka,
            'batch4' => $batch4,
        ];
    }

    /**
     * @param  array<string, mixed>  $flocks
     * @param  array<string, User>  $users
     */
    private function seedVaccinationsAndHealth(Farm $gusau, Farm $anka, array $flocks, array $users): void
    {
        $manager = $users['gusau_manager'];
        $ankaManager = $users['anka_manager'];
        $scheduleId = VaccinationSchedule::query()->first()?->id;

        /** @var PoultryBatch $batch1 */
        $batch1 = $flocks['batch1'];
        /** @var PoultryBatch $batch2 */
        $batch2 = $flocks['batch2'];
        /** @var PoultryBatch $batch3 */
        $batch3 = $flocks['batch3'];

        // Completed, Scheduled (due in 2 days), and Overdue (3 days ago)
        VaccinationRecord::query()->create([
            'farm_id' => $gusau->id,
            'poultry_batch_id' => $batch1->id,
            'vaccination_schedule_id' => $scheduleId,
            'vaccine_name' => 'Newcastle Disease (Lasota)',
            'scheduled_date' => now()->subWeeks(6)->toDateString(),
            'administered_date' => now()->subWeeks(6)->toDateString(),
            'status' => VaccinationStatus::Completed,
            'birds_vaccinated' => 2390,
            'administered_by' => 'Dr. S. Ibrahim (Vet)',
            'observations' => 'Given in cool drinking water early morning.',
            'recorded_by' => $manager->id,
        ]);

        VaccinationRecord::query()->create([
            'farm_id' => $gusau->id,
            'poultry_batch_id' => $batch1->id,
            'vaccination_schedule_id' => $scheduleId,
            'vaccine_name' => 'ND Lasota Quarterly Booster',
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'status' => VaccinationStatus::Scheduled,
            'observations' => 'Upcoming routine booster.',
            'recorded_by' => $manager->id,
        ]);

        VaccinationRecord::query()->create([
            'farm_id' => $anka->id,
            'poultry_batch_id' => $batch3->id,
            'vaccination_schedule_id' => $scheduleId,
            'vaccine_name' => 'Infectious Bronchitis Booster',
            'scheduled_date' => now()->subDays(3)->toDateString(),
            'status' => VaccinationStatus::Overdue,
            'observations' => 'Waiting for cold-chain vial delivery from Gusau.',
            'recorded_by' => $ankaManager->id,
        ]);

        HealthRecord::query()->create([
            'farm_id' => $gusau->id,
            'poultry_batch_id' => $batch1->id,
            'pen_id' => $flocks['gusau_pen1']->id,
            'flock_allocation_id' => $flocks['alloc1']->id,
            'record_date' => now()->subDays(4)->toDateString(),
            'type' => HealthRecordType::Medication,
            'title' => 'Vitamin C + Electrolytes Anti-Heat Dose',
            'medication_name' => 'VitaStress Soluble Powder',
            'dosage' => '100g per 200L water for 3 days',
            'cost' => 12500,
            'vet_name' => 'Dr. S. Ibrahim',
            'notes' => 'Given during hot afternoon spell.',
            'recorded_by' => $manager->id,
        ]);

        HealthRecord::query()->create([
            'farm_id' => $gusau->id,
            'poultry_batch_id' => $batch2->id,
            'pen_id' => $flocks['gusau_pen2']->id,
            'flock_allocation_id' => $flocks['alloc2']->id,
            'record_date' => now()->subDays(9)->toDateString(),
            'type' => HealthRecordType::VetVisit,
            'title' => 'Older Layer Health & Cull Inspection',
            'cost' => 18000,
            'vet_name' => 'Dr. S. Ibrahim',
            'notes' => 'Recommended selling 250 non-laying hens and watching feed-to-egg coverage.',
            'recorded_by' => $manager->id,
        ]);

        HealthRecord::query()->create([
            'farm_id' => $anka->id,
            'poultry_batch_id' => $batch3->id,
            'pen_id' => $flocks['anka_pen1']->id,
            'flock_allocation_id' => $flocks['alloc3']->id,
            'record_date' => now()->subDays(2)->toDateString(),
            'type' => HealthRecordType::Treatment,
            'title' => 'Deworming Treatment (Piperazine)',
            'medication_name' => 'Piperazine Citrate',
            'dosage' => '1ml per litre drinking water',
            'cost' => 9500,
            'vet_name' => 'Dr. S. Ibrahim',
            'notes' => 'Routine quarterly deworming.',
            'recorded_by' => $ankaManager->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $flocks
     * @param  array<string, User>  $users
     * @return array<string, InventoryItem>
     */
    private function seedInventoryAndTransfers(Farm $gusau, Farm $anka, array $flocks, array $users): array
    {
        $storekeeper = $users['inventory'];
        $ankaManager = $users['anka_manager'];

        $itemsSpec = [
            'gusau_layer' => [
                'farm_id' => $gusau->id,
                'sku' => 'FEED-LAY-25',
                'name' => 'Layer Mash 25kg',
                'category' => InventoryCategory::Feed,
                'feed_stage' => FeedStage::LayerMash,
                'base_unit' => 'kg',
                'default_pack_unit' => 'bag_25kg',
                'pack_weight_kg' => 25,
                'current_stock' => 2250,
                'reorder_level' => 750,
                'unit_cost' => 640,
            ],
            'gusau_grower' => [
                'farm_id' => $gusau->id,
                'sku' => 'FEED-GRW-25',
                'name' => 'Grower Mash 25kg',
                'category' => InventoryCategory::Feed,
                'feed_stage' => FeedStage::GrowerMash,
                'base_unit' => 'kg',
                'default_pack_unit' => 'bag_25kg',
                'pack_weight_kg' => 25,
                'current_stock' => 625,
                'reorder_level' => 250,
                'unit_cost' => 600,
            ],
            'gusau_chick' => [
                'farm_id' => $gusau->id,
                'sku' => 'FEED-CHK-25',
                'name' => 'Chick Mash 25kg',
                'category' => InventoryCategory::Feed,
                'feed_stage' => FeedStage::ChickMash,
                'base_unit' => 'kg',
                'default_pack_unit' => 'bag_25kg',
                'pack_weight_kg' => 25,
                'current_stock' => 300,
                'reorder_level' => 200,
                'unit_cost' => 700,
            ],
            'gusau_vit' => [
                'farm_id' => $gusau->id,
                'sku' => 'MED-VITC-100',
                'name' => 'Vitamin C Stress Pack 100g',
                'category' => InventoryCategory::Medication,
                'feed_stage' => null,
                'base_unit' => 'unit',
                'default_pack_unit' => 'unit',
                'pack_weight_kg' => null,
                'current_stock' => 6,
                'reorder_level' => 15, // Intentionally below reorder level for realistic Low Stock alert
                'unit_cost' => 1800,
            ],
            'gusau_vaccine' => [
                'farm_id' => $gusau->id,
                'sku' => 'VAC-LAS-1000',
                'name' => 'Lasota Vaccine 1000-Dose Vial',
                'category' => InventoryCategory::Vaccine,
                'feed_stage' => null,
                'base_unit' => 'vial',
                'default_pack_unit' => 'vial',
                'pack_weight_kg' => null,
                'current_stock' => 12,
                'reorder_level' => 5,
                'unit_cost' => 3500,
            ],
            'gusau_crates' => [
                'farm_id' => $gusau->id,
                'sku' => 'PKG-CRATE-30',
                'name' => 'Plastic 30-Egg Crates',
                'category' => InventoryCategory::Packaging,
                'feed_stage' => null,
                'base_unit' => 'unit',
                'default_pack_unit' => 'unit',
                'pack_weight_kg' => null,
                'current_stock' => 450,
                'reorder_level' => 100,
                'unit_cost' => 950,
            ],
            'anka_layer' => [
                'farm_id' => $anka->id,
                'sku' => 'FEED-LAY-25',
                'name' => 'Layer Mash 25kg',
                'category' => InventoryCategory::Feed,
                'feed_stage' => FeedStage::LayerMash,
                'base_unit' => 'kg',
                'default_pack_unit' => 'bag_25kg',
                'pack_weight_kg' => 25,
                'current_stock' => 1475,
                'reorder_level' => 500,
                'unit_cost' => 640,
            ],
        ];

        $items = [];
        foreach ($itemsSpec as $key => $spec) {
            /** @var InventoryItem $item */
            $item = InventoryItem::query()->create([...$spec, 'is_active' => true]);
            $items[$key] = $item;
        }

        // Feed consumption/issuance history across recent days (gives realistic KPI & feed days remaining)
        InventoryTransaction::query()->create([
            'farm_id' => $gusau->id,
            'inventory_item_id' => $items['gusau_layer']->id,
            'type' => InventoryTransactionType::Receipt,
            'input_quantity' => 150,
            'input_unit' => 'bag_25kg',
            'quantity_base' => 3750,
            'balance_after' => 3750,
            'unit_cost' => 640,
            'transaction_date' => now()->subDays(14)->toDateString(),
            'reason' => 'Mill delivery received',
            'recorded_by' => $storekeeper->id,
        ]);

        InventoryTransaction::query()->create([
            'farm_id' => $gusau->id,
            'inventory_item_id' => $items['gusau_layer']->id,
            'type' => InventoryTransactionType::Consumption,
            'input_quantity' => 40,
            'input_unit' => 'bag_25kg',
            'quantity_base' => -1000,
            'balance_after' => 2750,
            'unit_cost' => 640,
            'transaction_date' => now()->subDays(4)->toDateString(),
            'poultry_batch_id' => $flocks['batch1']->id,
            'flock_allocation_id' => $flocks['alloc1']->id,
            'pen_id' => $flocks['gusau_pen1']->id,
            'reason' => 'Daily layer mash feeding',
            'recorded_by' => $storekeeper->id,
        ]);

        InventoryTransaction::query()->create([
            'farm_id' => $gusau->id,
            'inventory_item_id' => $items['gusau_layer']->id,
            'type' => InventoryTransactionType::Consumption,
            'input_quantity' => 20,
            'input_unit' => 'bag_25kg',
            'quantity_base' => -500,
            'balance_after' => 2250,
            'unit_cost' => 640,
            'transaction_date' => now()->subDays(2)->toDateString(),
            'poultry_batch_id' => $flocks['batch2']->id,
            'flock_allocation_id' => $flocks['alloc2']->id,
            'pen_id' => $flocks['gusau_pen2']->id,
            'reason' => 'Old layer mash feeding',
            'recorded_by' => $storekeeper->id,
        ]);

        // Transfer 1: Fully received (500 kg Layer Mash Gusau -> Anka)
        $trf1 = InventoryTransfer::query()->create([
            'transfer_reference' => 'TRF-GUS-'.now()->subDays(8)->format('Ymd').'-0001',
            'from_farm_id' => $gusau->id,
            'to_farm_id' => $anka->id,
            'transfer_date' => now()->subDays(8)->toDateString(),
            'status' => InventoryTransferStatus::Received,
            'dispatched_by' => $storekeeper->id,
            'received_by' => $ankaManager->id,
            'received_at' => now()->subDays(8)->addHours(4),
            'notes' => 'Weekly Layer Mash restock for Anka Pen 1.',
        ]);
        InventoryTransferItem::query()->create([
            'inventory_transfer_id' => $trf1->id,
            'source_inventory_item_id' => $items['gusau_layer']->id,
            'destination_inventory_item_id' => $items['anka_layer']->id,
            'quantity_dispatched_base' => 500,
            'quantity_received_base' => 500,
        ]);

        // Transfer 2: Partially received with shortage note
        $trf2 = InventoryTransfer::query()->create([
            'transfer_reference' => 'TRF-GUS-'.now()->subDays(3)->format('Ymd').'-0002',
            'from_farm_id' => $gusau->id,
            'to_farm_id' => $anka->id,
            'transfer_date' => now()->subDays(3)->toDateString(),
            'status' => InventoryTransferStatus::PartiallyReceived,
            'dispatched_by' => $storekeeper->id,
            'received_by' => $ankaManager->id,
            'received_at' => now()->subDays(3)->addHours(3),
            'discrepancy_notes' => '1 bag torn during offloading in rain.',
        ]);
        InventoryTransferItem::query()->create([
            'inventory_transfer_id' => $trf2->id,
            'source_inventory_item_id' => $items['gusau_layer']->id,
            'destination_inventory_item_id' => $items['anka_layer']->id,
            'quantity_dispatched_base' => 250,
            'quantity_received_base' => 225,
            'discrepancy_reason' => '1 x 25kg bag damaged by rain',
        ]);

        // Transfer 3: Currently Dispatched (ready to confirm receipt in UI)
        $trf3 = InventoryTransfer::query()->create([
            'transfer_reference' => 'TRF-GUS-'.now()->format('Ymd').'-0003',
            'from_farm_id' => $gusau->id,
            'to_farm_id' => $anka->id,
            'transfer_date' => now()->toDateString(),
            'status' => InventoryTransferStatus::Dispatched,
            'dispatched_by' => $storekeeper->id,
            'notes' => 'Lasota vaccine vials sent in cooler box.',
        ]);
        InventoryTransferItem::query()->create([
            'inventory_transfer_id' => $trf3->id,
            'source_inventory_item_id' => $items['gusau_vaccine']->id,
            'quantity_dispatched_base' => 3,
            'quantity_received_base' => 0,
        ]);

        return $items;
    }

    /**
     * @param  array<string, mixed>  $flocks
     * @param  array<string, Customer>  $customers
     * @param  array<string, Supplier>  $suppliers
     * @param  array<string, InventoryItem>  $inventory
     * @param  array<string, User>  $users
     */
    private function seedEggProductionAndCommercial(
        Farm $gusau,
        Farm $anka,
        array $flocks,
        array $customers,
        array $suppliers,
        array $inventory,
        array $users,
    ): void {
        $manager = $users['gusau_manager'];
        $ankaManager = $users['anka_manager'];
        $salesOfficer = $users['sales'];

        $jumbo = EggGrade::query()->where('code', 'JUMBO')->firstOrFail();
        $large = EggGrade::query()->where('code', 'LARGE')->firstOrFail();
        $medium = EggGrade::query()->where('code', 'MEDIUM')->firstOrFail();
        $small = EggGrade::query()->where('code', 'SMALL')->firstOrFail();
        $cracked = EggGrade::query()->where('code', 'CRACKED')->firstOrFail();

        $gusauBalances = [$jumbo->id => 0, $large->id => 0, $medium->id => 0, $small->id => 0, $cracked->id => 0];
        $ankaBalances = [$jumbo->id => 0, $large->id => 0, $medium->id => 0, $small->id => 0, $cracked->id => 0];

        // 14 rolling days of daily egg production across Gusau Pens 1 & 2 and Anka Pen 1
        for ($d = 13; $d >= 0; $d--) {
            $dateStr = now()->subDays($d)->toDateString();

            // Gusau Batch 1 (~1,890 eggs/day = 63 crates)
            $g1 = [
                $jumbo->id => 360,
                $large->id => 930,
                $medium->id => 450,
                $small->id => 120,
                $cracked->id => 30,
            ];
            foreach ($g1 as $gradeId => $qty) {
                EggProduction::query()->create([
                    'farm_id' => $gusau->id,
                    'pen_id' => $flocks['gusau_pen1']->id,
                    'poultry_batch_id' => $flocks['batch1']->id,
                    'flock_allocation_id' => $flocks['alloc1']->id,
                    'production_date' => $dateStr,
                    'egg_grade_id' => $gradeId,
                    'quantity_eggs' => $qty,
                    'measured_egg_mass_kg' => round(($qty * 60) / 1000, 3),
                    'recorded_by' => $manager->id,
                ]);
                $gusauBalances[$gradeId] += $qty;
            }

            // Gusau Batch 2 (~810 eggs/day = 27 crates, declining old layers)
            $g2 = [
                $large->id => 420,
                $medium->id => 300,
                $small->id => 60,
                $cracked->id => 30,
            ];
            foreach ($g2 as $gradeId => $qty) {
                EggProduction::query()->create([
                    'farm_id' => $gusau->id,
                    'pen_id' => $flocks['gusau_pen2']->id,
                    'poultry_batch_id' => $flocks['batch2']->id,
                    'flock_allocation_id' => $flocks['alloc2']->id,
                    'production_date' => $dateStr,
                    'egg_grade_id' => $gradeId,
                    'quantity_eggs' => $qty,
                    'measured_egg_mass_kg' => round(($qty * 62) / 1000, 3),
                    'recorded_by' => $manager->id,
                ]);
                $gusauBalances[$gradeId] += $qty;
            }

            // Anka Batch 3 (~1,440 eggs/day = 48 crates)
            $a3 = [
                $jumbo->id => 180,
                $large->id => 750,
                $medium->id => 390,
                $small->id => 90,
                $cracked->id => 30,
            ];
            foreach ($a3 as $gradeId => $qty) {
                EggProduction::query()->create([
                    'farm_id' => $anka->id,
                    'pen_id' => $flocks['anka_pen1']->id,
                    'poultry_batch_id' => $flocks['batch3']->id,
                    'flock_allocation_id' => $flocks['alloc3']->id,
                    'production_date' => $dateStr,
                    'egg_grade_id' => $gradeId,
                    'quantity_eggs' => $qty,
                    'measured_egg_mass_kg' => round(($qty * 59) / 1000, 3),
                    'recorded_by' => $ankaManager->id,
                ]);
                $ankaBalances[$gradeId] += $qty;
            }
        }

        // Record cumulative opening production movements + 1 damaged write-off
        foreach ($gusauBalances as $gradeId => $eggs) {
            EggStockMovement::query()->create([
                'farm_id' => $gusau->id,
                'egg_grade_id' => $gradeId,
                'movement_date' => now()->toDateString(),
                'type' => EggStockMovementType::ProductionIn,
                'quantity_eggs' => $eggs,
                'balance_after_eggs' => $eggs,
                'reason' => '14-day egg collection from Gusau pens',
                'recorded_by' => $manager->id,
            ]);
        }

        $gusauBalances[$cracked->id] -= 60;
        EggStockMovement::query()->create([
            'farm_id' => $gusau->id,
            'egg_grade_id' => $cracked->id,
            'movement_date' => now()->subDay()->toDateString(),
            'type' => EggStockMovementType::DamagedWriteoff,
            'quantity_eggs' => -60,
            'balance_after_eggs' => $gusauBalances[$cracked->id],
            'reason' => 'Broken eggs cleared from store tray',
            'recorded_by' => $manager->id,
        ]);

        foreach ($ankaBalances as $gradeId => $eggs) {
            EggStockMovement::query()->create([
                'farm_id' => $anka->id,
                'egg_grade_id' => $gradeId,
                'movement_date' => now()->toDateString(),
                'type' => EggStockMovementType::ProductionIn,
                'quantity_eggs' => $eggs,
                'balance_after_eggs' => $eggs,
                'reason' => '14-day egg collection from Anka Pen 1',
                'recorded_by' => $ankaManager->id,
            ]);
        }

        // Fulfilled Booking + linked Paid Sale
        $bkFulfilled = EggBooking::query()->create([
            'booking_reference' => 'BK-GUS-'.now()->subDays(5)->format('Ymd').'-001',
            'farm_id' => $gusau->id,
            'fulfillment_scope' => BookingScope::SingleFarm,
            'customer_id' => $customers['depot_gusau']->id,
            'egg_grade_id' => $large->id,
            'crates_ordered' => 120,
            'crates_fulfilled' => 120,
            'crates_remaining' => 0,
            'agreed_crate_price' => 4500,
            'queue_position' => 1,
            'projected_ready_date' => now()->subDays(2)->toDateString(),
            'safe_promised_date' => now()->subDay()->toDateString(),
            'promised_date' => now()->subDay()->toDateString(),
            'status' => BookingStatus::Fulfilled,
            'is_at_risk' => false,
            'recorded_by' => $salesOfficer->id,
        ]);

        $sale1 = Sale::query()->create([
            'invoice_number' => 'INV-GUS-'.now()->subDays(2)->format('Ymd').'-0001',
            'farm_id' => $gusau->id,
            'customer_id' => $customers['depot_gusau']->id,
            'egg_booking_id' => $bkFulfilled->id,
            'sale_date' => now()->subDays(2)->toDateString(),
            'subtotal' => 540000,
            'discount_amount' => 0,
            'total_amount' => 540000,
            'amount_paid' => 540000,
            'balance_due' => 0,
            'payment_status' => PaymentStatus::Paid,
            'status' => SaleStatus::Completed,
            'notes' => 'Picked up cleanly by depot van.',
            'recorded_by' => $salesOfficer->id,
        ]);

        SaleItem::query()->create([
            'sale_id' => $sale1->id,
            'product_type' => SaleProductType::Eggs,
            'egg_grade_id' => $large->id,
            'description' => 'Large Eggs (Crate)',
            'unit' => 'crate',
            'quantity' => 120,
            'quantity_eggs' => 3600,
            'unit_price' => 4500,
            'line_total' => 540000,
        ]);
        $gusauBalances[$large->id] -= 3600;
        EggStockMovement::query()->create([
            'farm_id' => $gusau->id,
            'egg_grade_id' => $large->id,
            'movement_date' => now()->subDays(2)->toDateString(),
            'type' => EggStockMovementType::SaleOut,
            'quantity_eggs' => -3600,
            'balance_after_eggs' => $gusauBalances[$large->id],
            'reference_type' => Sale::class,
            'reference_id' => $sale1->id,
            'reason' => "Sale {$sale1->invoice_number}",
            'recorded_by' => $salesOfficer->id,
        ]);

        SalePayment::query()->create([
            'sale_id' => $sale1->id,
            'payment_date' => now()->subDays(2)->toDateString(),
            'amount' => 540000,
            'method' => PaymentMethod::BankTransfer,
            'reference' => 'GTB-40122',
            'recorded_by' => $salesOfficer->id,
        ]);

        EggBookingFulfillment::query()->create([
            'egg_booking_id' => $bkFulfilled->id,
            'sale_id' => $sale1->id,
            'farm_id' => $gusau->id,
            'egg_grade_id' => $large->id,
            'crates_fulfilled' => 120,
            'eggs_fulfilled' => 3600,
            'fulfilled_at' => now()->subDays(2),
        ]);

        EggBookingDeposit::query()->create([
            'egg_booking_id' => $bkFulfilled->id,
            'type' => BookingDepositType::Deposit,
            'amount' => 200000,
            'method' => PaymentMethod::BankTransfer,
            'reference' => 'DEP-40100',
            'recorded_by' => $salesOfficer->id,
        ]);
        EggBookingDeposit::query()->create([
            'egg_booking_id' => $bkFulfilled->id,
            'sale_id' => $sale1->id,
            'type' => BookingDepositType::AppliedToSale,
            'amount' => 200000,
            'method' => PaymentMethod::Cash,
            'reference' => $sale1->invoice_number,
            'recorded_by' => $salesOfficer->id,
        ]);

        // Partially Fulfilled Booking + Partial Sale
        $bkPartial = EggBooking::query()->create([
            'booking_reference' => 'BK-GUS-'.now()->subDays(2)->format('Ymd').'-002',
            'farm_id' => $gusau->id,
            'fulfillment_scope' => BookingScope::SingleFarm,
            'customer_id' => $customers['bakery']->id,
            'egg_grade_id' => $medium->id,
            'crates_ordered' => 150,
            'crates_fulfilled' => 60,
            'crates_remaining' => 90,
            'agreed_crate_price' => 4200,
            'queue_position' => 1,
            'projected_ready_date' => now()->addDays(2)->toDateString(),
            'safe_promised_date' => now()->addDays(3)->toDateString(),
            'promised_date' => now()->addDays(3)->toDateString(),
            'status' => BookingStatus::PartiallyFulfilled,
            'is_at_risk' => false,
            'notes' => 'Bakery took 60 crates; 90 crates waiting.',
            'recorded_by' => $salesOfficer->id,
        ]);

        $sale2 = Sale::query()->create([
            'invoice_number' => 'INV-GUS-'.now()->subDay()->format('Ymd').'-0002',
            'farm_id' => $gusau->id,
            'customer_id' => $customers['bakery']->id,
            'egg_booking_id' => $bkPartial->id,
            'sale_date' => now()->subDay()->toDateString(),
            'subtotal' => 252000,
            'discount_amount' => 0,
            'total_amount' => 252000,
            'amount_paid' => 152000,
            'balance_due' => 100000,
            'payment_status' => PaymentStatus::Partial,
            'status' => SaleStatus::Completed,
            'recorded_by' => $salesOfficer->id,
        ]);
        $sale2Item = SaleItem::query()->create([
            'sale_id' => $sale2->id,
            'product_type' => SaleProductType::Eggs,
            'egg_grade_id' => $medium->id,
            'description' => 'Medium Eggs (Crate)',
            'unit' => 'crate',
            'quantity' => 60,
            'quantity_eggs' => 1800,
            'unit_price' => 4200,
            'line_total' => 252000,
        ]);
        $gusauBalances[$medium->id] -= 1800;
        EggStockMovement::query()->create([
            'farm_id' => $gusau->id,
            'egg_grade_id' => $medium->id,
            'movement_date' => now()->subDay()->toDateString(),
            'type' => EggStockMovementType::SaleOut,
            'quantity_eggs' => -1800,
            'balance_after_eggs' => $gusauBalances[$medium->id],
            'reference_type' => Sale::class,
            'reference_id' => $sale2->id,
            'reason' => "Sale {$sale2->invoice_number}",
            'recorded_by' => $salesOfficer->id,
        ]);
        SalePayment::query()->create([
            'sale_id' => $sale2->id,
            'payment_date' => now()->subDay()->toDateString(),
            'amount' => 152000,
            'method' => PaymentMethod::Pos,
            'reference' => 'POS-8821',
            'recorded_by' => $salesOfficer->id,
        ]);
        EggBookingFulfillment::query()->create([
            'egg_booking_id' => $bkPartial->id,
            'sale_id' => $sale2->id,
            'farm_id' => $gusau->id,
            'egg_grade_id' => $medium->id,
            'crates_fulfilled' => 60,
            'eggs_fulfilled' => 1800,
            'fulfilled_at' => now()->subDay(),
        ]);

        // Customer return on Sale 2 (1 resaleable crate + 1 damaged crate)
        SaleReturn::query()->create([
            'sale_id' => $sale2->id,
            'sale_item_id' => $sale2Item->id,
            'return_date' => now()->toDateString(),
            'quantity' => 1,
            'quantity_eggs' => 30,
            'condition' => SaleReturnCondition::Resaleable,
            'refund_amount' => 4200,
            'reason' => '1 extra crate returned intact by bakery driver',
            'recorded_by' => $salesOfficer->id,
        ]);
        $gusauBalances[$medium->id] += 30;
        EggStockMovement::query()->create([
            'farm_id' => $gusau->id,
            'egg_grade_id' => $medium->id,
            'movement_date' => now()->toDateString(),
            'type' => EggStockMovementType::ReturnIn,
            'quantity_eggs' => 30,
            'balance_after_eggs' => $gusauBalances[$medium->id],
            'reference_type' => Sale::class,
            'reference_id' => $sale2->id,
            'reason' => 'Resaleable return from bakery',
            'recorded_by' => $salesOfficer->id,
        ]);
        SaleReturn::query()->create([
            'sale_id' => $sale2->id,
            'sale_item_id' => $sale2Item->id,
            'return_date' => now()->toDateString(),
            'quantity' => 1,
            'quantity_eggs' => 30,
            'condition' => SaleReturnCondition::Damaged,
            'refund_amount' => 4200,
            'reason' => '1 crate cracked at loading bay',
            'recorded_by' => $salesOfficer->id,
        ]);

        // Queued pooled booking & single-farm booking + 1 cancelled booking with refund
        $bkQueuedPooled = EggBooking::query()->create([
            'booking_reference' => 'BK-ALL-'.now()->format('Ymd').'-003',
            'farm_id' => null,
            'fulfillment_scope' => BookingScope::Pooled,
            'customer_id' => $customers['distributor_sokoto']->id,
            'egg_grade_id' => null,
            'crates_ordered' => 220,
            'crates_fulfilled' => 0,
            'crates_remaining' => 220,
            'agreed_crate_price' => 4400,
            'queue_position' => 2,
            'projected_ready_date' => now()->addDays(2)->toDateString(),
            'safe_promised_date' => now()->addDays(4)->toDateString(),
            'promised_date' => now()->addDays(4)->toDateString(),
            'status' => BookingStatus::Queued,
            'is_at_risk' => false,
            'notes' => 'Mixed saleable grades pooled from Gusau + Anka.',
            'recorded_by' => $salesOfficer->id,
        ]);
        EggBookingDeposit::query()->create([
            'egg_booking_id' => $bkQueuedPooled->id,
            'type' => BookingDepositType::Deposit,
            'amount' => 300000,
            'method' => PaymentMethod::BankTransfer,
            'reference' => 'ZEN-77102',
            'recorded_by' => $salesOfficer->id,
        ]);

        $bkCancelled = EggBooking::query()->create([
            'booking_reference' => 'BK-ANK-'.now()->subDays(4)->format('Ymd').'-004',
            'farm_id' => $anka->id,
            'fulfillment_scope' => BookingScope::SingleFarm,
            'customer_id' => $customers['retail_anka']->id,
            'egg_grade_id' => $large->id,
            'crates_ordered' => 40,
            'crates_fulfilled' => 0,
            'crates_remaining' => 0,
            'queue_position' => 99,
            'projected_ready_date' => now()->subDay()->toDateString(),
            'safe_promised_date' => now()->toDateString(),
            'promised_date' => now()->toDateString(),
            'status' => BookingStatus::Cancelled,
            'is_at_risk' => false,
            'notes' => 'Cancelled because buyer rescheduled trip.',
            'recorded_by' => $ankaManager->id,
        ]);
        EggBookingDeposit::query()->create([
            'egg_booking_id' => $bkCancelled->id,
            'type' => BookingDepositType::Deposit,
            'amount' => 40000,
            'method' => PaymentMethod::Cash,
            'recorded_by' => $ankaManager->id,
        ]);
        EggBookingDeposit::query()->create([
            'egg_booking_id' => $bkCancelled->id,
            'type' => BookingDepositType::Refund,
            'amount' => 40000,
            'method' => PaymentMethod::Cash,
            'notes' => 'Refunded upon cancellation',
            'recorded_by' => $ankaManager->id,
        ]);

        $this->forecastService->recalculateQueue();

        // Anka direct sale (paid) + Walk-in reserved override sale + Unpaid spent-layer sale + Manure sale
        $sale3 = Sale::query()->create([
            'invoice_number' => 'INV-ANK-'.now()->format('Ymd').'-0003',
            'farm_id' => $anka->id,
            'customer_id' => $customers['retail_anka']->id,
            'sale_date' => now()->toDateString(),
            'subtotal' => 225000,
            'discount_amount' => 0,
            'total_amount' => 225000,
            'amount_paid' => 225000,
            'balance_due' => 0,
            'payment_status' => PaymentStatus::Paid,
            'status' => SaleStatus::Completed,
            'recorded_by' => $ankaManager->id,
        ]);
        SaleItem::query()->create([
            'sale_id' => $sale3->id,
            'product_type' => SaleProductType::Eggs,
            'egg_grade_id' => $large->id,
            'description' => 'Large Eggs (Crate)',
            'unit' => 'crate',
            'quantity' => 50,
            'quantity_eggs' => 1500,
            'unit_price' => 4500,
            'line_total' => 225000,
        ]);
        $ankaBalances[$large->id] -= 1500;
        EggStockMovement::query()->create([
            'farm_id' => $anka->id,
            'egg_grade_id' => $large->id,
            'movement_date' => now()->toDateString(),
            'type' => EggStockMovementType::SaleOut,
            'quantity_eggs' => -1500,
            'balance_after_eggs' => $ankaBalances[$large->id],
            'reference_type' => Sale::class,
            'reference_id' => $sale3->id,
            'reason' => "Sale {$sale3->invoice_number}",
            'recorded_by' => $ankaManager->id,
        ]);
        SalePayment::query()->create([
            'sale_id' => $sale3->id,
            'payment_date' => now()->toDateString(),
            'amount' => 225000,
            'method' => PaymentMethod::Cash,
            'recorded_by' => $ankaManager->id,
        ]);

        // Manure + Spent layer invoice (Unpaid / credit)
        $sale4 = Sale::query()->create([
            'invoice_number' => 'INV-GUS-'.now()->subDays(5)->format('Ymd').'-0004',
            'farm_id' => $gusau->id,
            'customer_id' => $customers['spent_buyer']->id,
            'sale_date' => now()->subDays(5)->toDateString(),
            'subtotal' => 950000,
            'discount_amount' => 0,
            'total_amount' => 950000,
            'amount_paid' => 600000,
            'balance_due' => 350000,
            'payment_status' => PaymentStatus::Partial,
            'status' => SaleStatus::Completed,
            'recorded_by' => $salesOfficer->id,
        ]);
        SaleItem::query()->create([
            'sale_id' => $sale4->id,
            'product_type' => SaleProductType::SpentLayers,
            'poultry_batch_id' => $flocks['batch2']->id,
            'description' => 'Spent Layer Hens (Batch GUS-2025-02)',
            'unit' => 'bird',
            'quantity' => 250,
            'unit_price' => 3800,
            'line_total' => 950000,
        ]);
        SalePayment::query()->create([
            'sale_id' => $sale4->id,
            'payment_date' => now()->subDays(5)->toDateString(),
            'amount' => 600000,
            'method' => PaymentMethod::BankTransfer,
            'reference' => 'UBA-55920',
            'recorded_by' => $salesOfficer->id,
        ]);

        $sale5 = Sale::query()->create([
            'invoice_number' => 'INV-GUS-'.now()->subDays(1)->format('Ymd').'-0005',
            'farm_id' => $gusau->id,
            'customer_id' => $customers['walkin']->id,
            'sale_date' => now()->subDay()->toDateString(),
            'subtotal' => 75000,
            'discount_amount' => 0,
            'total_amount' => 75000,
            'amount_paid' => 75000,
            'balance_due' => 0,
            'payment_status' => PaymentStatus::Paid,
            'status' => SaleStatus::Completed,
            'recorded_by' => $salesOfficer->id,
        ]);
        SaleItem::query()->create([
            'sale_id' => $sale5->id,
            'product_type' => SaleProductType::Manure,
            'poultry_batch_id' => $flocks['batch1']->id,
            'description' => 'Dry Poultry Manure (50kg Bag)',
            'unit' => 'bag',
            'quantity' => 50,
            'unit_price' => 1500,
            'line_total' => 75000,
        ]);
        SalePayment::query()->create([
            'sale_id' => $sale5->id,
            'payment_date' => now()->subDay()->toDateString(),
            'amount' => 75000,
            'method' => PaymentMethod::Cash,
            'recorded_by' => $salesOfficer->id,
        ]);

        // Procurements + Supplier Payments
        $po1 = Procurement::query()->create([
            'reference' => 'PO-GUS-'.now()->subDays(14)->format('Ymd').'-0001',
            'farm_id' => $gusau->id,
            'supplier_id' => $suppliers['feed']->id,
            'purchase_date' => now()->subDays(14)->toDateString(),
            'invoice_number' => 'KAD-MILL-901',
            'total_amount' => 2400000,
            'amount_paid' => 1800000,
            'balance_due' => 600000,
            'payment_status' => PaymentStatus::Partial,
            'notes' => '150 bags of 25kg Layer Mash',
            'recorded_by' => $salesOfficer->id,
        ]);
        ProcurementItem::query()->create([
            'procurement_id' => $po1->id,
            'inventory_item_id' => $inventory['gusau_layer']->id,
            'description' => 'Layer Mash 25kg',
            'input_quantity' => 150,
            'input_unit' => 'bag_25kg',
            'unit_cost' => 16000,
            'line_total' => 2400000,
        ]);
        ProcurementPayment::query()->create([
            'procurement_id' => $po1->id,
            'payment_date' => now()->subDays(14)->toDateString(),
            'amount' => 1200000,
            'method' => PaymentMethod::BankTransfer,
            'reference' => 'FBN-1102',
            'recorded_by' => $salesOfficer->id,
        ]);
        ProcurementPayment::query()->create([
            'procurement_id' => $po1->id,
            'payment_date' => now()->subDays(5)->toDateString(),
            'amount' => 600000,
            'method' => PaymentMethod::BankTransfer,
            'reference' => 'FBN-1188',
            'recorded_by' => $salesOfficer->id,
        ]);

        $po2 = Procurement::query()->create([
            'reference' => 'PO-ANK-'.now()->subDays(6)->format('Ymd').'-0002',
            'farm_id' => $anka->id,
            'supplier_id' => $suppliers['vet']->id,
            'purchase_date' => now()->subDays(6)->toDateString(),
            'invoice_number' => 'AREWA-441',
            'total_amount' => 42000,
            'amount_paid' => 42000,
            'balance_due' => 0,
            'payment_status' => PaymentStatus::Paid,
            'recorded_by' => $ankaManager->id,
        ]);
        ProcurementItem::query()->create([
            'procurement_id' => $po2->id,
            'inventory_item_id' => $inventory['gusau_vaccine']->id,
            'description' => 'Lasota Vaccine 1000-Dose Vial',
            'input_quantity' => 12,
            'input_unit' => 'vial',
            'unit_cost' => 3500,
            'line_total' => 42000,
        ]);
        ProcurementPayment::query()->create([
            'procurement_id' => $po2->id,
            'payment_date' => now()->subDays(6)->toDateString(),
            'amount' => 42000,
            'method' => PaymentMethod::Cash,
            'recorded_by' => $ankaManager->id,
        ]);

        // Expenses across seeded ExpenseCategory rows
        $categories = ExpenseCategory::query()->pluck('id', 'name');
        $fallbackCatId = (int) ExpenseCategory::query()->firstOrFail()->id;

        $expenseSeeds = [
            ['farm_id' => $gusau->id, 'cat' => 'Fuel & Power (Diesel / NEPA)', 'desc' => 'Diesel for Gusau generator (80 litres)', 'amount' => 96000, 'days_ago' => 10, 'vendor' => 'Total Fuel Station Gusau'],
            ['farm_id' => $gusau->id, 'cat' => 'Staff Salaries & Wages', 'desc' => 'Monthly wages for Gusau pen attendants', 'amount' => 280000, 'days_ago' => 5, 'vendor' => 'Gusau Staff Payroll'],
            ['farm_id' => $gusau->id, 'cat' => 'Transport & Delivery', 'desc' => 'Truck hire for feed bags from Kaduna', 'amount' => 75000, 'days_ago' => 7, 'vendor' => 'Mallam Audu Haulage'],
            ['farm_id' => $anka->id, 'cat' => 'Fuel & Power (Diesel / NEPA)', 'desc' => 'Fuel for Anka borehole pump & lighting', 'amount' => 54000, 'days_ago' => 4, 'vendor' => 'Anka Filling Station'],
            ['farm_id' => $anka->id, 'cat' => 'Repairs & Maintenance', 'desc' => 'Repaired Pen 1 side curtain netting', 'amount' => 24500, 'days_ago' => 2, 'vendor' => 'Gusau Farm Hardware Store'],
        ];

        foreach ($expenseSeeds as $idx => $exp) {
            $farmCode = $exp['farm_id'] === $gusau->id ? 'GUS' : 'ANK';
            Expense::query()->create([
                'reference' => sprintf('EXP-%s-%s-%04d', $farmCode, now()->subDays($exp['days_ago'])->format('Ymd'), $idx + 1),
                'farm_id' => $exp['farm_id'],
                'expense_category_id' => (int) ($categories[$exp['cat']] ?? $fallbackCatId),
                'poultry_batch_id' => $exp['farm_id'] === $gusau->id ? $flocks['batch1']->id : $flocks['batch3']->id,
                'expense_date' => now()->subDays($exp['days_ago'])->toDateString(),
                'description' => $exp['desc'],
                'amount' => $exp['amount'],
                'payment_method' => PaymentMethod::Cash,
                'vendor_name' => $exp['vendor'],
                'recorded_by' => $salesOfficer->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $flocks
     * @param  array<string, InventoryItem>  $inventory
     * @param  array<string, User>  $users
     */
    private function seedFinanceWeatherAlertsAndLogs(
        Farm $gusau,
        Farm $anka,
        array $flocks,
        array $inventory,
        array $users,
    ): void {
        $salesOfficer = $users['sales'];
        $manager = $users['gusau_manager'];
        $ankaManager = $users['anka_manager'];
        $admin = $users['admin'];
        $worker = $users['gusau_worker'];

        /** @var FinancialAccount $cashGusau */
        $cashGusau = FinancialAccount::query()->firstOrCreate(
            ['code' => 'CASH-GUS'],
            ['farm_id' => $gusau->id, 'name' => 'Gusau Farm Cash', 'type' => FinancialAccountType::Cash, 'is_active' => true],
        );
        /** @var FinancialAccount $cashAnka */
        $cashAnka = FinancialAccount::query()->firstOrCreate(
            ['code' => 'CASH-ANK'],
            ['farm_id' => $anka->id, 'name' => 'Anka Farm Cash', 'type' => FinancialAccountType::Cash, 'is_active' => true],
        );
        /** @var FinancialAccount $bankMain */
        $bankMain = FinancialAccount::query()->firstOrCreate(
            ['code' => 'BANK-MAIN'],
            ['farm_id' => null, 'name' => 'Anka Integrated Farms Bank', 'type' => FinancialAccountType::Bank, 'is_active' => true],
        );

        // Cash & Bank ledger entries with realistic balances
        FinancialTransaction::query()->create([
            'financial_account_id' => $cashGusau->id,
            'farm_id' => $gusau->id,
            'reference' => 'FIN-CASHGUS-0001',
            'transaction_date' => now()->subDays(3)->toDateString(),
            'type' => FinancialTransactionType::Inflow,
            'amount' => 450000,
            'balance_after' => 450000,
            'category' => 'egg_sales',
            'description' => 'Walk-in and counter egg sales cash collected',
            'recorded_by' => $salesOfficer->id,
        ]);
        FinancialTransaction::query()->create([
            'financial_account_id' => $cashGusau->id,
            'farm_id' => $gusau->id,
            'reference' => 'TRF-SEED-0001-OUT',
            'transaction_date' => now()->subDays(2)->toDateString(),
            'type' => FinancialTransactionType::TransferOut,
            'amount' => 300000,
            'balance_after' => 150000,
            'category' => 'internal_transfer',
            'description' => 'Gusau cash deposited into company bank account',
            'related_type' => FinancialAccount::class,
            'related_id' => $bankMain->id,
            'recorded_by' => $salesOfficer->id,
        ]);
        $cashGusau->update(['current_balance' => 150000]);

        FinancialTransaction::query()->create([
            'financial_account_id' => $cashAnka->id,
            'farm_id' => $anka->id,
            'reference' => 'FIN-CASHANK-0001',
            'transaction_date' => now()->toDateString(),
            'type' => FinancialTransactionType::Inflow,
            'amount' => 225000,
            'balance_after' => 225000,
            'category' => 'egg_sales',
            'description' => 'Anka cash egg sales (Hajia Zainab Store)',
            'recorded_by' => $ankaManager->id,
        ]);
        $cashAnka->update(['current_balance' => 225000]);

        FinancialTransaction::query()->create([
            'financial_account_id' => $bankMain->id,
            'farm_id' => null,
            'reference' => 'FIN-BANK-0001',
            'transaction_date' => now()->subDays(5)->toDateString(),
            'type' => FinancialTransactionType::Inflow,
            'amount' => 1650000,
            'balance_after' => 1650000,
            'category' => 'wholesale_transfers',
            'description' => 'Wholesale customer bank transfers & booking deposits',
            'recorded_by' => $salesOfficer->id,
        ]);
        FinancialTransaction::query()->create([
            'financial_account_id' => $bankMain->id,
            'farm_id' => null,
            'reference' => 'TRF-SEED-0001-IN',
            'transaction_date' => now()->subDays(2)->toDateString(),
            'type' => FinancialTransactionType::TransferIn,
            'amount' => 300000,
            'balance_after' => 1950000,
            'category' => 'internal_transfer',
            'description' => 'Gusau cash deposited into company bank account',
            'related_type' => FinancialAccount::class,
            'related_id' => $cashGusau->id,
            'recorded_by' => $salesOfficer->id,
        ]);
        FinancialTransaction::query()->create([
            'financial_account_id' => $bankMain->id,
            'farm_id' => $gusau->id,
            'reference' => 'FIN-BANK-0002',
            'transaction_date' => now()->subDay()->toDateString(),
            'type' => FinancialTransactionType::Outflow,
            'amount' => 600000,
            'balance_after' => 1350000,
            'category' => 'supplier_payment',
            'description' => 'Installment transfer to Kaduna Agro Feed Mill',
            'recorded_by' => $salesOfficer->id,
        ]);
        $bankMain->update(['current_balance' => 1350000]);

        // 4-day External Weather Forecasts for Gusau & Anka
        $weatherPattern = [
            ['offset' => 0, 'tmax' => 33.0, 'tmin' => 19.0, 'rh' => 32.0, 'rain' => 0.0, 'wind' => 14.0, 'thi' => 26.08, 'level' => WeatherStressLevel::Normal, 'advice' => 'Outside forecast looks comfortable for poultry. Keep normal pen checks.'],
            ['offset' => 1, 'tmax' => 36.0, 'tmin' => 21.0, 'rh' => 42.0, 'rain' => 0.0, 'wind' => 18.0, 'thi' => 29.14, 'level' => WeatherStressLevel::ModerateHeat, 'advice' => 'Warm day ahead (36°C). Keep pens well aired and refill cool water tanks early.'],
            ['offset' => 2, 'tmax' => 39.5, 'tmin' => 23.0, 'rh' => 45.0, 'rain' => 0.0, 'wind' => 16.0, 'thi' => 31.94, 'level' => WeatherStressLevel::SevereHeat, 'advice' => 'Outside forecast shows 39.5°C heat. Open curtains, give cool water + vitamin C, and avoid moving birds in afternoon.'],
            ['offset' => 3, 'tmax' => 31.0, 'tmin' => 18.5, 'rh' => 55.0, 'rain' => 0.0, 'wind' => 15.0, 'thi' => 26.92, 'level' => WeatherStressLevel::Normal, 'advice' => 'Outside forecast looks comfortable for poultry. Keep normal pen checks.'],
        ];

        foreach ([$gusau, $anka] as $farm) {
            foreach ($weatherPattern as $day) {
                FarmWeatherForecast::query()->create([
                    'farm_id' => $farm->id,
                    'forecast_date' => now()->addDays($day['offset'])->toDateString(),
                    'temp_max_c' => $day['tmax'],
                    'temp_min_c' => $day['tmin'],
                    'humidity_max_pct' => $day['rh'],
                    'precipitation_mm' => $day['rain'],
                    'wind_speed_max_kmh' => $day['wind'],
                    'thi_max' => $day['thi'],
                    'stress_level' => $day['level'],
                    'advisory_summary' => $day['advice'],
                    'provider' => 'open_meteo',
                    'fetched_at' => now(),
                ]);
            }
        }

        // Operational Alerts (Open, Acknowledged, Resolved)
        $rules = AlertRule::query()->get()->keyBy('code');

        if ($rule = $rules->get('low_store_stock')) {
            $vitItem = $inventory['gusau_vit'];
            Alert::query()->create([
                'alert_rule_id' => $rule->id,
                'farm_id' => $gusau->id,
                'alert_type' => $rule->alert_type,
                'severity' => AlertSeverity::Warning,
                'status' => AlertStatus::Open,
                'title' => "Low stock: {$vitItem->name}",
                'message' => "{$vitItem->name} at Gusau Farm has 6 unit left (reorder level is 15 unit).",
                'dedupe_key' => "low-stock-{$vitItem->id}",
                'related_type' => InventoryItem::class,
                'related_id' => $vitItem->id,
                'triggered_at' => now()->subHours(5),
            ]);
        }

        if ($rule = $rules->get('vaccination_overdue')) {
            Alert::query()->create([
                'alert_rule_id' => $rule->id,
                'farm_id' => $anka->id,
                'alert_type' => $rule->alert_type,
                'severity' => AlertSeverity::Critical,
                'status' => AlertStatus::Open,
                'title' => 'Overdue vaccine: Infectious Bronchitis Booster',
                'message' => 'Batch ANK-2026-01 at Anka Farm missed its scheduled booster 3 days ago.',
                'dedupe_key' => 'vac-overdue-seed-1',
                'related_type' => PoultryBatch::class,
                'related_id' => $flocks['batch3']->id,
                'triggered_at' => now()->subHours(4),
            ]);
        }

        if ($rule = $rules->get('weather_advisory')) {
            $heatDate = now()->addDays(2)->toDateString();
            Alert::query()->create([
                'alert_rule_id' => $rule->id,
                'farm_id' => $gusau->id,
                'alert_type' => $rule->alert_type,
                'severity' => AlertSeverity::Critical,
                'status' => AlertStatus::Open,
                'title' => "Very Hot (Heat Risk) forecast for Gusau Farm ({$heatDate})",
                'message' => 'Outside forecast shows 39.5°C heat in 2 days. Prepare cool water & Vitamin C early.',
                'dedupe_key' => "weather-{$gusau->id}-{$heatDate}",
                'triggered_at' => now()->subHours(2),
            ]);
        }

        if ($rule = $rules->get('spent_layer_removal')) {
            Alert::query()->create([
                'alert_rule_id' => $rule->id,
                'farm_id' => $gusau->id,
                'alert_type' => $rule->alert_type,
                'severity' => AlertSeverity::Warning,
                'status' => AlertStatus::Acknowledged,
                'title' => 'Review old layers in GUS-2025-02',
                'message' => 'GUS-2025-02 is 88 weeks old with 47% laying rate over 7 days. Consider selling remaining hens as spent layers.',
                'dedupe_key' => "spent-layer-{$flocks['batch2']->id}-".now()->toDateString(),
                'related_type' => PoultryBatch::class,
                'related_id' => $flocks['batch2']->id,
                'triggered_at' => now()->subDay(),
                'acknowledged_by' => $manager->id,
                'acknowledged_at' => now()->subHours(18),
            ]);
        }

        if ($rule = $rules->get('abnormal_mortality')) {
            Alert::query()->create([
                'alert_rule_id' => $rule->id,
                'farm_id' => $gusau->id,
                'alert_type' => $rule->alert_type,
                'severity' => AlertSeverity::Critical,
                'status' => AlertStatus::Resolved,
                'title' => 'High bird deaths in GUS-2026-01',
                'message' => '12 bird deaths recorded during hot afternoon.',
                'dedupe_key' => "mortality-seed-{$flocks['batch1']->id}",
                'related_type' => PoultryBatch::class,
                'related_id' => $flocks['batch1']->id,
                'triggered_at' => now()->subDays(10),
                'acknowledged_by' => $manager->id,
                'acknowledged_at' => now()->subDays(10)->addHour(),
                'resolved_by' => $manager->id,
                'resolved_at' => now()->subDays(9),
                'resolution_notes' => 'Opened side curtains and administered VitaStress in cool water.',
            ]);
        }

        $ankaWorker = $users['anka_worker'];

        // Approval Requests (Pending, Approved, Rejected) — use quiet save to skip sending mail during seeding
        ApprovalRequest::withoutEvents(function () use ($gusau, $anka, $flocks, $worker, $ankaWorker, $manager, $admin): void {
            ApprovalRequest::query()->create([
                'farm_id' => $gusau->id,
                'action_type' => 'inventory_adjustment',
                'approvable_type' => InventoryItem::class,
                'approvable_id' => $flocks['batch1']->id,
                'payload' => ['item' => 'Layer Mash 25kg', 'adjustment_kg' => -25, 'reason' => 'Torn bag swept up'],
                'reason' => 'Write off 1 torn 25kg Layer Mash bag in store.',
                'status' => ApprovalStatus::Pending,
                'requested_by' => $worker->id,
            ]);

            ApprovalRequest::query()->create([
                'farm_id' => $anka->id,
                'action_type' => 'pen_capacity_override',
                'payload' => ['pen' => 'Anka Pen 1', 'requested_birds' => 2850],
                'reason' => 'Temporary holding during transfer day.',
                'status' => ApprovalStatus::Approved,
                'requested_by' => $ankaWorker->id,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now()->subDays(5),
                'review_notes' => 'Approved for 48 hours only.',
            ]);

            ApprovalRequest::query()->create([
                'farm_id' => $gusau->id,
                'action_type' => 'booking_reservation_override',
                'payload' => ['crates_requested' => 45],
                'reason' => 'Walk-in cash sale into booked crates.',
                'status' => ApprovalStatus::Rejected,
                'requested_by' => $worker->id,
                'reviewed_by' => $manager->id,
                'reviewed_at' => now()->subDays(2),
                'review_notes' => 'Hold stock for wholesale booking customer pickup tomorrow morning.',
            ]);
        });

        // Audit Logs
        AuditLog::query()->create([
            'user_id' => $admin->id,
            'farm_id' => $gusau->id,
            'action' => 'created',
            'auditable_type' => PoultryBatch::class,
            'auditable_id' => $flocks['batch1']->id,
            'new_values' => ['batch_code' => 'GUS-2026-01', 'initial_quantity' => 2400],
            'reason' => 'Initial farm batch registration',
            'created_at' => now()->subDays(7),
        ]);
        AuditLog::query()->create([
            'user_id' => $manager->id,
            'farm_id' => $gusau->id,
            'action' => 'approved',
            'auditable_type' => FlockDisposal::class,
            'auditable_id' => $flocks['batch2']->id,
            'new_values' => ['disposed_quantity' => 250],
            'reason' => 'Spent layer sale cleared',
            'created_at' => now()->subDays(6),
        ]);

        // In-App Database Notifications for Header Bell & Notifications Inbox
        $sampleNotifications = [
            [
                'user_id' => $admin->id,
                'category' => 'Overdue Vaccine',
                'severity' => 'critical',
                'title' => 'Overdue vaccine: Infectious Bronchitis Booster',
                'message' => 'Batch ANK-2026-01 at Anka Farm missed its scheduled booster 3 days ago.',
                'farm_name' => 'Anka Farm',
                'action_url' => '/health/vaccinations',
                'action_label' => 'Open Vaccines',
                'read' => false,
            ],
            [
                'user_id' => $admin->id,
                'category' => 'Approval Request',
                'severity' => 'warning',
                'title' => 'Approval needed: inventory_adjustment',
                'message' => 'Write off 1 torn 25kg Layer Mash bag in store.',
                'farm_name' => 'Gusau Farm',
                'action_url' => '/admin/approvals',
                'action_label' => 'Review Request',
                'read' => false,
            ],
            [
                'user_id' => $admin->id,
                'category' => 'Bad Weather Forecast',
                'severity' => 'warning',
                'title' => 'Very Hot (Heat Risk) forecast for Gusau Farm',
                'message' => 'Outside forecast shows 39.5°C heat in 2 days. Prepare cool water & Vitamin C early.',
                'farm_name' => 'Gusau Farm',
                'action_url' => '/alerts',
                'action_label' => 'View Alerts',
                'read' => false,
            ],
            [
                'user_id' => $ankaManager->id,
                'category' => 'Incoming Stock Transfer',
                'severity' => 'info',
                'title' => 'Lasota Vaccine vials sent from Gusau Farm',
                'message' => '3 vials dispatched to Anka Farm. Confirm receipt once items arrive.',
                'farm_name' => 'Anka Farm',
                'action_url' => '/inventory/transfers',
                'action_label' => 'Receive Transfer',
                'read' => false,
            ],
            [
                'user_id' => $admin->id,
                'category' => 'New Egg Booking',
                'severity' => 'info',
                'title' => 'New booking BK-ALL: 220 crates',
                'message' => 'Sokoto Fresh Mart Distributors booked 220 crates (Any Good Eggs).',
                'farm_name' => 'All Farms (Pooled)',
                'action_url' => '/bookings',
                'action_label' => 'Open Queue',
                'read' => true,
            ],
        ];

        foreach ($sampleNotifications as $note) {
            DB::table('notifications')->insert([
                'id' => Str::uuid()->toString(),
                'type' => SystemEventNotification::class,
                'notifiable_type' => User::class,
                'notifiable_id' => $note['user_id'],
                'data' => json_encode([
                    'category' => $note['category'],
                    'severity' => $note['severity'],
                    'title' => $note['title'],
                    'message' => $note['message'],
                    'farm_name' => $note['farm_name'],
                    'action_url' => $note['action_url'],
                    'action_label' => $note['action_label'],
                ], JSON_THROW_ON_ERROR),
                'read_at' => $note['read'] ? now()->subHours(2) : null,
                'created_at' => now()->subHour(),
                'updated_at' => now()->subHour(),
            ]);
        }
    }
}
