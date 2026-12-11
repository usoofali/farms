<?php

use App\Enums\ApprovalStatus;
use App\Enums\UserRole;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('creating and updating farms writes immutable audit log entries', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::SystemAdmin->value);

    $this->actingAs($admin);

    $farm = Farm::factory()->create(['name' => 'Initial Farm Name']);
    $farm->update(['name' => 'Updated Farm Name']);

    $createdLog = AuditLog::query()
        ->where('auditable_type', Farm::class)
        ->where('auditable_id', $farm->id)
        ->where('action', 'created')
        ->first();

    $updatedLog = AuditLog::query()
        ->where('auditable_type', Farm::class)
        ->where('auditable_id', $farm->id)
        ->where('action', 'updated')
        ->first();

    expect($createdLog)->not->toBeNull()
        ->and($createdLog->user_id)->toBe($admin->id)
        ->and($updatedLog)->not->toBeNull()
        ->and($updatedLog->old_values['name'])->toBe('Initial Farm Name')
        ->and($updatedLog->new_values['name'])->toBe('Updated Farm Name');
});

test('authorised manager can approve and reject pending farm approval requests', function (): void {
    $farm = Farm::factory()->create();
    $worker = User::factory()->create();
    $worker->assignRole(UserRole::FarmWorker->value);

    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $pendingApprove = ApprovalRequest::query()->create([
        'farm_id' => $farm->id,
        'action_type' => 'inventory_adjustment',
        'payload' => ['delta' => -2],
        'reason' => 'Damaged feed bags',
        'status' => ApprovalStatus::Pending,
        'requested_by' => $worker->id,
    ]);

    $pendingReject = ApprovalRequest::query()->create([
        'farm_id' => $farm->id,
        'action_type' => 'pen_capacity_override',
        'payload' => ['extra_birds' => 150],
        'reason' => 'Overflow request',
        'status' => ApprovalStatus::Pending,
        'requested_by' => $worker->id,
    ]);

    $this->actingAs($worker)
        ->post(route('admin.approvals.approve', $pendingApprove))
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('admin.approvals.approve', $pendingApprove), [
            'review_notes' => 'Verified in store',
        ])
        ->assertRedirect();

    $this->actingAs($manager)
        ->post(route('admin.approvals.reject', $pendingReject), [
            'review_notes' => 'Too crowded',
        ])
        ->assertRedirect();

    expect($pendingApprove->fresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($pendingApprove->fresh()->reviewed_by)->toBe($manager->id)
        ->and($pendingReject->fresh()->status)->toBe(ApprovalStatus::Rejected);
});

test('requesters cannot approve or reject their own approval requests', function (): void {
    $farm = Farm::factory()->create();
    $manager = User::factory()->create();
    $manager->assignRole(UserRole::FarmManager->value);
    $manager->farms()->attach($farm->id, ['is_primary' => true]);

    $ownRequest = ApprovalRequest::query()->create([
        'farm_id' => $farm->id,
        'action_type' => 'pen_capacity_override',
        'payload' => ['extra_birds' => 50],
        'reason' => 'Self request test',
        'status' => ApprovalStatus::Pending,
        'requested_by' => $manager->id,
    ]);

    $this->actingAs($manager)
        ->post(route('admin.approvals.approve', $ownRequest))
        ->assertSessionHas('error', 'You cannot review your own approval request.');

    $this->actingAs($manager)
        ->post(route('admin.approvals.reject', $ownRequest))
        ->assertSessionHas('error', 'You cannot review your own approval request.');

    expect($ownRequest->fresh()->status)->toBe(ApprovalStatus::Pending);
});
