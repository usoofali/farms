<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\UserRole;
use App\Http\Requests\RoleStoreRequest;
use App\Http\Requests\RoleUpdateRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleManagementController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 10), 5), 50);

        $roles = Role::query()
            ->withCount(['permissions', 'users'])
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(static fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions_count' => (int) ($role->permissions_count ?? 0),
                'users_count' => (int) ($role->users_count ?? 0),
                'is_protected' => $role->name === UserRole::SystemAdmin->value,
            ]);

        return Inertia::render('admin/roles/Index', [
            'roles' => $roles,
            'filters' => [
                'search' => $search,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/roles/Create', [
            'permissionGroups' => PermissionName::grouped(),
        ]);
    }

    public function store(RoleStoreRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $this->authorizeGrantedPermissions($actor, $validated['permissions']);

        $role = DB::transaction(function () use ($validated, $auditLogger): Role {
            /** @var Role $role */
            $role = Role::create([
                'name' => strtolower($validated['name']),
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($validated['permissions']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $auditLogger->log(
                action: 'created',
                auditable: $role,
                newValues: [
                    'name' => $role->name,
                    'permissions' => $validated['permissions'],
                ],
            );

            return $role;
        });

        return redirect()
            ->route('admin.roles.index')
            ->with('success', "Role \"{$role->name}\" created successfully.");
    }

    public function edit(Role $role): Response
    {
        return Inertia::render('admin/roles/Edit', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'is_protected' => $role->name === UserRole::SystemAdmin->value,
                'permissions' => $role->permissions()->pluck('name')->values()->all(),
            ],
            'permissionGroups' => PermissionName::grouped(),
        ]);
    }

    public function update(RoleUpdateRequest $request, Role $role, AuditLogger $auditLogger): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        if ($role->name === UserRole::SystemAdmin->value) {
            if (! $actor->hasRole(UserRole::SystemAdmin->value)) {
                abort(403, 'Only a System Admin can update the system-admin role.');
            }

            if ($validated['name'] !== UserRole::SystemAdmin->value) {
                return back()->withErrors([
                    'name' => 'The core system-admin role cannot be renamed.',
                ]);
            }

            return back()->with('error', 'The core system-admin role permissions are locked.');
        }

        $this->authorizeGrantedPermissions($actor, $validated['permissions']);

        DB::transaction(function () use ($validated, $role, $auditLogger): void {
            $oldName = $role->name;
            $oldPermissions = $role->permissions()->pluck('name')->values()->all();

            $role->update(['name' => strtolower($validated['name'])]);
            $role->syncPermissions($validated['permissions']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $auditLogger->log(
                action: 'updated',
                auditable: $role,
                oldValues: [
                    'name' => $oldName,
                    'permissions' => $oldPermissions,
                ],
                newValues: [
                    'name' => $role->name,
                    'permissions' => $validated['permissions'],
                ],
            );
        });

        return redirect()
            ->route('admin.roles.index')
            ->with('success', "Role \"{$role->name}\" updated successfully.");
    }

    public function destroy(Role $role, AuditLogger $auditLogger): RedirectResponse
    {
        if ($role->name === UserRole::SystemAdmin->value) {
            return back()->with('error', 'The core system-admin role cannot be deleted.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', 'Cannot delete a role that is still assigned to users.');
        }

        $name = $role->name;
        $permissions = $role->permissions()->pluck('name')->values()->all();
        $roleId = $role->id;

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $auditLogger->log(
            action: 'deleted',
            oldValues: [
                'id' => $roleId,
                'name' => $name,
                'permissions' => $permissions,
            ],
        );

        return redirect()
            ->route('admin.roles.index')
            ->with('success', "Role \"{$name}\" deleted.");
    }

    /**
     * @param  list<string>  $permissions
     */
    private function authorizeGrantedPermissions(User $actor, array $permissions): void
    {
        if ($actor->hasRole(UserRole::SystemAdmin->value)) {
            return;
        }

        foreach ($permissions as $permission) {
            abort_unless($actor->can($permission), 403, 'You cannot grant permissions you do not hold.');
        }
    }
}
