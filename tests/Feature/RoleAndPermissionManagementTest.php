<?php

use App\Enums\PermissionName;
use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('system admin can create a custom role with selected permissions', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $response = $this->actingAs($admin)->post(route('admin.roles.store'), [
        'name' => 'veterinary-officer',
        'permissions' => [
            PermissionName::FarmsView->value,
            PermissionName::HealthView->value,
            PermissionName::HealthCreate->value,
        ],
    ]);

    $response->assertRedirect(route('admin.roles.index'));

    $role = Role::findByName('veterinary-officer', 'web');
    expect($role->hasPermissionTo(PermissionName::HealthCreate->value))->toBeTrue()
        ->and($role->hasPermissionTo(PermissionName::FarmsCreate->value))->toBeFalse();
});

test('newly created custom role grants immediate permission-based access without hardcoded role checks', function (): void {
    $customRole = Role::create(['name' => 'pen-inspector', 'guard_name' => 'web']);
    $customRole->syncPermissions([PermissionName::PensView->value]);

    $user = User::factory()->create();
    $user->assignRole($customRole);

    $this->actingAs($user)
        ->get(route('pens.index'))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('pens.create'))
        ->assertForbidden();
});

test('direct per-user permissions work independently of role permissions', function (): void {
    $user = User::factory()->create();
    $user->assignRole(UserRole::FarmWorker->value);

    $this->actingAs($user)
        ->get(route('farms.create'))
        ->assertForbidden();

    $user->givePermissionTo(PermissionName::FarmsCreate->value);

    $this->actingAs($user)
        ->get(route('farms.create'))
        ->assertOk();
});

test('roles index enforces roles.view permission and returns paginated data', function (): void {
    $worker = User::factory()->create();
    $worker->assignRole(UserRole::FarmWorker->value);

    $this->actingAs($worker)
        ->get(route('admin.roles.index'))
        ->assertForbidden();

    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $this->actingAs($admin)
        ->get(route('admin.roles.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/roles/Index')
            ->has('roles.data')
            ->has('roles.links')
            ->has('roles.total')
        );
});

test('core system-admin role and roles with assigned users cannot be deleted', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $systemAdminRole = Role::findByName(UserRole::SystemAdmin->value, 'web');

    $this->actingAs($admin)
        ->delete(route('admin.roles.destroy', $systemAdminRole))
        ->assertRedirect();

    expect(Role::query()->where('id', $systemAdminRole->id)->exists())->toBeTrue();

    $workerRole = Role::findByName(UserRole::FarmWorker->value, 'web');
    $worker = User::factory()->create();
    $worker->assignRole($workerRole);

    $this->actingAs($admin)
        ->delete(route('admin.roles.destroy', $workerRole))
        ->assertRedirect();

    expect(Role::query()->where('id', $workerRole->id)->exists())->toBeTrue();

    $unusedRole = Role::create(['name' => 'temporary-role', 'guard_name' => 'web']);

    $this->actingAs($admin)
        ->delete(route('admin.roles.destroy', $unusedRole))
        ->assertRedirect(route('admin.roles.index'));

    expect(Role::query()->where('id', $unusedRole->id)->exists())->toBeFalse();
});
