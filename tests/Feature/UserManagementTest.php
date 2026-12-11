<?php

use App\Enums\PermissionName;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('admin can create a user with roles direct permissions and farm assignments', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);
    $farm = Farm::factory()->create(['code' => 'GUS', 'name' => 'Gusau Farm']);

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Musa Bello',
            'email' => 'musa@ankafarms.test',
            'phone' => '+2348012345678',
            'job_title' => 'Farm Supervisor',
            'password' => 'StrongPass#123',
            'password_confirmation' => 'StrongPass#123',
            'is_active' => true,
            'roles' => [UserRole::FarmSupervisor->value],
            'permissions' => [PermissionName::ReportsExport->value],
            'farm_ids' => [$farm->id],
            'primary_farm_id' => $farm->id,
        ])
        ->assertRedirect(route('admin.users.index'));

    $created = User::query()->where('email', 'musa@ankafarms.test')->firstOrFail();

    expect($created->hasRole(UserRole::FarmSupervisor->value))->toBeTrue()
        ->and($created->hasDirectPermission(PermissionName::ReportsExport->value))->toBeTrue()
        ->and($created->canAccessFarm($farm->id))->toBeTrue();
});

test('deactivated users are immediately logged out and blocked from authenticated routes', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $staff = User::factory()->create(['is_active' => true]);
    $staff->assignRole(UserRole::FarmWorker->value);

    $this->actingAs($admin)
        ->post(route('admin.users.toggle-active', $staff), [
            'reason' => 'Staff resigned',
        ])
        ->assertRedirect();

    expect($staff->fresh()->is_active)->toBeFalse();

    $this->actingAs($staff->fresh())
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('non-admin users without users.view permission cannot access user management', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole(UserRole::FarmWorker->value);

    $this->actingAs($worker)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});
