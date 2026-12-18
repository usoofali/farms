<?php

use App\Actions\Flock\RegisterBatchAction;
use App\Enums\AlertSeverity;
use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Enums\BatchStage;
use App\Enums\InventoryCategory;
use App\Enums\UserRole;
use App\Enums\VaccinationStatus;
use App\Enums\WeatherStressLevel;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\EggGrade;
use App\Models\EggProduction;
use App\Models\Farm;
use App\Models\FarmWeatherForecast;
use App\Models\FlockAllocation;
use App\Models\InventoryItem;
use App\Models\Pen;
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Notifications\OperationalAlertNotification;
use App\Services\AlertEvaluationService;
use Database\Seeders\AlertRuleSeeder;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, EggGradeSeeder::class, AlertRuleSeeder::class]);
});

test('alert engine triggers deduplicated alerts emails managers and supports acknowledge resolve and rule updates', function (): void {
    Notification::fake();

    $farm = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $pen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 3000]);

    $manager = User::factory()->create(['email' => 'manager@ankafarms.test']);
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    // 1. Overdue vaccination
    $youngBatch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'hatch_date' => now()->subWeeks(40)->toDateString(),
        'arrival_date' => now()->subWeeks(40)->toDateString(),
        'initial_quantity' => 1000,
    ], $manager);
    $youngBatch->update(['stage' => BatchStage::Laying]);
    $youngAlloc = FlockAllocation::query()->where('poultry_batch_id', $youngBatch->id)->firstOrFail();

    VaccinationRecord::query()->create([
        'farm_id' => $farm->id,
        'poultry_batch_id' => $youngBatch->id,
        'vaccine_name' => 'Lasota Booster',
        'scheduled_date' => now()->subDays(2)->toDateString(),
        'status' => VaccinationStatus::Scheduled,
    ]);

    // 2. Young layer egg drop (< 104 weeks, < 60% Hen-Day)
    $large = EggGrade::query()->where('code', 'FRESH')->firstOrFail();
    EggProduction::query()->create([
        'farm_id' => $farm->id,
        'pen_id' => $pen->id,
        'poultry_batch_id' => $youngBatch->id,
        'flock_allocation_id' => $youngAlloc->id,
        'egg_grade_id' => $large->id,
        'production_date' => now()->toDateString(),
        'quantity_eggs' => 400, // 40%
        'recorded_by' => $manager->id,
    ]);

    // 3. Old layer spent-layer removal advisory (>= 78 weeks, < 55%)
    $oldPen = Pen::factory()->create(['farm_id' => $farm->id, 'capacity' => 2000]);
    $oldBatch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'pen_id' => $oldPen->id,
        'hatch_date' => now()->subWeeks(110)->toDateString(),
        'arrival_date' => now()->subWeeks(110)->toDateString(),
        'initial_quantity' => 500,
    ], $manager);
    $oldBatch->update(['stage' => BatchStage::Laying]);
    $oldAlloc = FlockAllocation::query()->where('poultry_batch_id', $oldBatch->id)->firstOrFail();

    EggProduction::query()->create([
        'farm_id' => $farm->id,
        'pen_id' => $oldPen->id,
        'poultry_batch_id' => $oldBatch->id,
        'flock_allocation_id' => $oldAlloc->id,
        'egg_grade_id' => $large->id,
        'production_date' => now()->toDateString(),
        'quantity_eggs' => 200, // 40%
        'recorded_by' => $manager->id,
    ]);

    // 4. Low stock & Severe heat weather forecast
    InventoryItem::query()->create([
        'farm_id' => $farm->id,
        'sku' => 'VIT-C',
        'name' => 'Vitamin C Pack',
        'category' => InventoryCategory::Medication,
        'base_unit' => 'unit',
        'default_pack_unit' => 'unit',
        'current_stock' => 2,
        'reorder_level' => 10,
        'unit_cost' => 1500,
    ]);

    FarmWeatherForecast::query()->create([
        'farm_id' => $farm->id,
        'forecast_date' => now()->addDay()->toDateString(),
        'temp_max_c' => 41.0,
        'temp_min_c' => 25.0,
        'humidity_max_pct' => 50.0,
        'precipitation_mm' => 0.0,
        'wind_speed_max_kmh' => 15.0,
        'thi_max' => 33.71,
        'stress_level' => WeatherStressLevel::SevereHeat,
        'advisory_summary' => 'Severe heat expected tomorrow.',
        'provider' => 'open_meteo',
        'fetched_at' => now(),
    ]);

    $firstRun = app(AlertEvaluationService::class)->evaluateAll([$farm->id]);
    expect($firstRun['created'])->toBeGreaterThanOrEqual(5);

    Notification::assertSentTo($manager, OperationalAlertNotification::class);

    // Running again immediately must NOT create duplicate open alerts
    $secondRun = app(AlertEvaluationService::class)->evaluateAll([$farm->id]);
    expect($secondRun['created'])->toBe(0);

    $medicalAlert = Alert::query()->where('alert_type', AlertType::MedicalProductionDrop->value)->firstOrFail();
    $spentAlert = Alert::query()->where('alert_type', AlertType::SpentLayerRemoval->value)->firstOrFail();
    $weatherAlert = Alert::query()->where('alert_type', AlertType::WeatherAdvisory->value)->firstOrFail();

    expect($medicalAlert->related_id)->toBe($youngBatch->id)
        ->and($spentAlert->related_id)->toBe($oldBatch->id)
        ->and($weatherAlert->severity)->toBe(AlertSeverity::Critical);

    // Acknowledge & resolve workflow
    $this->actingAs($manager)
        ->post(route('alerts.acknowledge', $medicalAlert))
        ->assertRedirect();
    expect($medicalAlert->fresh()->status)->toBe(AlertStatus::Acknowledged);

    $this->actingAs($manager)
        ->post(route('alerts.resolve', $medicalAlert), [
            'resolution_notes' => 'Veterinarian examined flock and prescribed vitamins.',
        ])
        ->assertRedirect();
    expect($medicalAlert->fresh()->status)->toBe(AlertStatus::Resolved);

    // Manager updates alert rule threshold
    $rule = AlertRule::query()->where('code', 'abnormal_mortality')->firstOrFail();
    $this->actingAs($manager)
        ->put(route('alerts.rules.update', $rule), [
            'name' => 'Sudden High Bird Deaths',
            'severity' => AlertSeverity::Critical->value,
            'notify_email' => false,
            'is_active' => true,
            'criteria' => ['max_daily_mortality_pct' => 2.5],
        ])
        ->assertRedirect();

    expect($rule->fresh()->notify_email)->toBeFalse()
        ->and($rule->fresh()->criteria['max_daily_mortality_pct'])->toBe(2.5);
});
