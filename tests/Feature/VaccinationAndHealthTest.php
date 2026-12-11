<?php

use App\Actions\Flock\RegisterBatchAction;
use App\Enums\HealthRecordType;
use App\Enums\UserRole;
use App\Enums\VaccinationStatus;
use App\Models\Farm;
use App\Models\HealthRecord;
use App\Models\User;
use App\Models\VaccinationRecord;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\VaccinationScheduleSeeder;

beforeEach(function (): void {
    $this->seed([RoleAndPermissionSeeder::class, VaccinationScheduleSeeder::class]);
});

test('new batch automatically generates scheduled vaccinations and manager can mark them done and log health notes', function (): void {
    $farm = Farm::factory()->create(['code' => 'GUS']);
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $batch = app(RegisterBatchAction::class)->execute([
        'origin_farm_id' => $farm->id,
        'hatch_date' => now()->toDateString(),
        'arrival_date' => now()->toDateString(),
        'initial_quantity' => 2800,
    ], $manager);

    $records = VaccinationRecord::query()->where('poultry_batch_id', $batch->id)->get();
    expect($records->count())->toBeGreaterThanOrEqual(7);

    $firstVaccine = $records->firstOrFail();

    $this->actingAs($manager)
        ->post(route('health.vaccinations.complete', $firstVaccine), [
            'administered_date' => now()->toDateString(),
            'birds_vaccinated' => 2800,
            'administered_by' => 'Dr. Bello',
            'observations' => 'Birds took vaccine well',
        ])
        ->assertSessionHas('success');

    expect($firstVaccine->fresh()->status)->toBe(VaccinationStatus::Completed)
        ->and($firstVaccine->fresh()->birds_vaccinated)->toBe(2800);

    $this->actingAs($manager)
        ->post(route('health.records.store'), [
            'poultry_batch_id' => $batch->id,
            'record_date' => now()->toDateString(),
            'type' => HealthRecordType::VetVisit->value,
            'title' => 'Routine brooding inspection',
            'vet_name' => 'Dr. Bello',
            'cost' => 15000,
        ])
        ->assertSessionHas('success');

    expect(HealthRecord::query()->where('poultry_batch_id', $batch->id)->count())->toBe(1);
});
