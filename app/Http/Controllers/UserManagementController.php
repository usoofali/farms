<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\UserRole;
use App\Http\Requests\UserStoreRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Models\Farm;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserManagementController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $roleFilter = $request->string('role')->trim()->toString();
        $statusFilter = $request->string('status')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $users = User::query()
            ->with(['roles:id,name', 'farms:id,code,name'])
            ->withCount('permissions')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('job_title', 'like', "%{$search}%");
                });
            })
            ->when($roleFilter !== '', function ($query) use ($roleFilter): void {
                $query->whereHas('roles', fn ($q) => $q->where('name', $roleFilter));
            })
            ->when($statusFilter !== '', function ($query) use ($statusFilter): void {
                $query->where('is_active', $statusFilter === 'active');
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (User $managedUser): array => [
                'id' => $managedUser->id,
                'name' => $managedUser->name,
                'email' => $managedUser->email,
                'phone' => $managedUser->phone,
                'job_title' => $managedUser->job_title,
                'is_active' => $managedUser->is_active,
                'last_login_at' => $managedUser->last_login_at?->toDateTimeString(),
                'roles' => $managedUser->roles->pluck('name')->values()->all(),
                'direct_permissions_count' => (int) ($managedUser->permissions_count ?? 0),
                'farms' => $managedUser->farms->map(static fn (Farm $f): array => [
                    'id' => $f->id,
                    'code' => $f->code,
                    'name' => $f->name,
                ])->values()->all(),
            ]);

        return Inertia::render('admin/users/Index', [
            'users' => $users,
            'roles' => Role::query()->orderBy('name')->pluck('name')->values()->all(),
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
                'status' => $statusFilter,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/users/Create', [
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'farms' => Farm::query()->orderBy('name')->get(['id', 'code', 'name']),
            'permissionGroups' => PermissionName::grouped(),
        ]);
    }

    public function store(UserStoreRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $this->authorizeAssignedPrivileges($actor, $validated['roles'], $validated['permissions'] ?? []);

        $createdUser = DB::transaction(function () use ($validated, $auditLogger): User {
            /** @var User $user */
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'job_title' => $validated['job_title'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
                'email_verified_at' => now(),
                'password' => Hash::make($validated['password']),
            ]);

            $user->syncRoles($validated['roles']);
            $user->syncPermissions($validated['permissions'] ?? []);

            $this->syncFarms(
                $user,
                $validated['farm_ids'] ?? [],
                isset($validated['primary_farm_id']) ? (int) $validated['primary_farm_id'] : null,
            );

            $auditLogger->log(
                action: 'created',
                auditable: $user,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $validated['roles'],
                    'direct_permissions' => $validated['permissions'] ?? [],
                    'farm_ids' => $validated['farm_ids'] ?? [],
                ],
            );

            return $user;
        });

        return redirect()
            ->route('admin.users.index')
            ->with('success', "User \"{$createdUser->name}\" created successfully.");
    }

    public function edit(User $user): Response
    {
        $user->load(['roles:id,name', 'permissions:id,name', 'farms:id,code,name']);
        $primaryFarm = $user->farms->firstWhere('pivot.is_primary', true);

        return Inertia::render('admin/users/Edit', [
            'managedUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'job_title' => $user->job_title,
                'is_active' => $user->is_active,
                'roles' => $user->roles->pluck('name')->values()->all(),
                'permissions' => $user->getDirectPermissions()->pluck('name')->values()->all(),
                'farm_ids' => $user->farms->pluck('id')->values()->all(),
                'primary_farm_id' => $primaryFarm?->id,
            ],
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'farms' => Farm::query()->orderBy('name')->get(['id', 'code', 'name']),
            'permissionGroups' => PermissionName::grouped(),
        ]);
    }

    public function update(UserUpdateRequest $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        if ($actor->id === $user->id && array_key_exists('is_active', $validated) && ! (bool) $validated['is_active']) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $this->authorizeAssignedPrivileges($actor, $validated['roles'], $validated['permissions'] ?? []);

        DB::transaction(function () use ($validated, $user, $auditLogger): void {
            $oldSnapshot = [
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'roles' => $user->getRoleNames()->values()->all(),
                'direct_permissions' => $user->getDirectPermissions()->pluck('name')->values()->all(),
                'farm_ids' => $user->farms()->pluck('farms.id')->values()->all(),
            ];

            $payload = [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'job_title' => $validated['job_title'] ?? null,
                'is_active' => $validated['is_active'] ?? $user->is_active,
            ];

            if (! empty($validated['password'])) {
                $payload['password'] = Hash::make($validated['password']);
            }

            if (! $payload['is_active'] && $user->is_active) {
                $payload['deactivated_at'] = now();
            } elseif ($payload['is_active']) {
                $payload['deactivated_at'] = null;
            }

            $user->update($payload);
            $user->syncRoles($validated['roles']);
            $user->syncPermissions($validated['permissions'] ?? []);

            $this->syncFarms(
                $user,
                $validated['farm_ids'] ?? [],
                isset($validated['primary_farm_id']) ? (int) $validated['primary_farm_id'] : null,
            );

            $auditLogger->log(
                action: 'updated',
                auditable: $user,
                oldValues: $oldSnapshot,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'roles' => $validated['roles'],
                    'direct_permissions' => $validated['permissions'] ?? [],
                    'farm_ids' => $validated['farm_ids'] ?? [],
                ],
            );
        });

        return redirect()
            ->route('admin.users.index')
            ->with('success', "User \"{$user->name}\" updated successfully.");
    }

    public function toggleActive(Request $request, User $user, AuditLogger $auditLogger): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($actor->id === $user->id) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $newState = ! $user->is_active;

        $user->update([
            'is_active' => $newState,
            'deactivated_at' => $newState ? null : now(),
        ]);

        $auditLogger->log(
            action: $newState ? 'activated' : 'deactivated',
            auditable: $user,
            oldValues: ['is_active' => ! $newState],
            newValues: ['is_active' => $newState],
            reason: $validated['reason'] ?? null,
        );

        $statusLabel = $newState ? 'activated' : 'deactivated';

        return back()->with('success', "User \"{$user->name}\" {$statusLabel}.");
    }

    /**
     * @param  list<int|string>  $farmIds
     */
    protected function syncFarms(User $user, array $farmIds, ?int $primaryFarmId): void
    {
        $syncData = [];

        foreach ($farmIds as $id) {
            $intId = (int) $id;
            $syncData[$intId] = [
                'is_primary' => $primaryFarmId !== null && $primaryFarmId === $intId,
            ];
        }

        $user->farms()->sync($syncData);
    }

    /**
     * @param  list<string>  $roles
     * @param  list<string>  $permissions
     */
    private function authorizeAssignedPrivileges(User $actor, array $roles, array $permissions): void
    {
        if ($actor->hasRole(UserRole::SystemAdmin->value)) {
            return;
        }

        if (in_array(UserRole::SystemAdmin->value, $roles, true)) {
            abort(403, 'Only a System Admin can assign the system-admin role.');
        }

        foreach ($permissions as $permission) {
            abort_unless($actor->can($permission), 403, 'You cannot assign permissions you do not hold.');
        }
    }
}
