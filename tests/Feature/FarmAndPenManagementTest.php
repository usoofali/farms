<?php

use App\Enums\FarmStatus;
use App\Enums\PenStatus;
use App\Enums\PenType;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\Pen;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('system admin can create update and delete an empty farm', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $this->actingAs($admin)
        ->post(route('farms.store'), [
            'code' => 'tsf',
            'name' => 'Tsafe Farm',
            'location' => 'Tsafe, Zamfara State',
            'latitude' => '11.9580000',
            'longitude' => '6.9210000',
            'status' => FarmStatus::Active->value,
            'established_year' => 2025,
        ])
        ->assertRedirect();

    $farm = Farm::query()->where('code', 'TSF')->first();
    expect($farm)->not->toBeNull();

    $this->actingAs($admin)
        ->put(route('farms.update', $farm), [
            'code' => 'TSF',
            'name' => 'Tsafe Layer Complex',
            'location' => 'Tsafe, Zamfara State',
            'status' => FarmStatus::Active->value,
        ])
        ->assertRedirect(route('farms.show', $farm));

    expect($farm->fresh()->name)->toBe('Tsafe Layer Complex');

    $this->actingAs($admin)
        ->delete(route('farms.destroy', $farm))
        ->assertRedirect(route('farms.index'));

    expect(Farm::query()->where('id', $farm->id)->exists())->toBeFalse();
});

test('farm manager only sees and accesses explicitly assigned farms', function (): void {
    $gusau = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);
    $anka = Farm::factory()->create(['code' => 'ANK', 'name' => 'Anka Farm']);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($gusau->id, ['is_primary' => true]);

    $this->actingAs($manager)
        ->get(route('farms.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('farms/Index')
            ->has('farms.data', 1)
            ->where('farms.data.0.code', 'GUS')
        );

    $this->actingAs($manager)
        ->get(route('farms.show', $gusau))
        ->assertOk();

    $this->actingAs($manager)
        ->get(route('farms.show', $anka))
        ->assertForbidden();
});

test('pens can be created and cannot be deleted or shrunk below live population', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);
    $farm = Farm::factory()->create();

    $this->actingAs($admin)
        ->post(route('pens.store'), [
            'farm_id' => $farm->id,
            'code' => 'pen-9',
            'name' => 'Layer Pen 9',
            'type' => PenType::Layer->value,
            'capacity' => 2800,
            'status' => PenStatus::Active->value,
        ])
        ->assertRedirect(route('pens.index'));

    $pen = Pen::query()->where('farm_id', $farm->id)->where('code', 'PEN-9')->firstOrFail();
    $pen->update(['current_population' => 1500]);

    $this->actingAs($admin)
        ->put(route('pens.update', $pen), [
            'farm_id' => $farm->id,
            'code' => 'PEN-9',
            'name' => 'Layer Pen 9',
            'type' => PenType::Layer->value,
            'capacity' => 1000,
            'status' => PenStatus::Active->value,
        ])
        ->assertSessionHasErrors('capacity');

    $this->actingAs($admin)
        ->delete(route('pens.destroy', $pen))
        ->assertSessionHas('error');

    expect(Pen::query()->where('id', $pen->id)->exists())->toBeTrue();
});
