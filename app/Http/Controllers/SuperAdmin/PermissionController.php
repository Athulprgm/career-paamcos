<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Staff;
use Database\Seeders\PermissionSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PermissionController extends Controller
{
    /**
     * Core system permission slugs referenced by RBAC middleware and controllers.
     *
     * @var array<int, string>
     */
    private const PROTECTED_CORE_SLUGS = [
        'view-deposits',
        'create-deposits',
        'manage-deposits',
        'view-commissions',
        'approve-commissions',
        'create-settlements',
        'view-reports',
        'export-reports',
        'view-employees',
        'view-shares',
        'create-shares',
        'verify-shares',
        'approve-shares',
        'manage-shares',
        'view-leads',
        'manage-leads',
        'manage-settings',
        'view-pigmi',
        'view-pigmi-reports',
        'verify-pigmi-payments',
        'manage-pigmi-customers',
        'manage-pigmi-agents',
        'manage-pigmi-qr',
    ];

    /**
     * Deprecated permission slugs that must not be restored during seeding.
     *
     * @var array<int, string>
     */
    private const DEPRECATED_SLUGS = [
        'create-customers',
    ];

    /**
     * Display permissions list, role matrices, and staff permission allocation.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $groupFilter = trim((string) $request->input('group', ''));

        $query = Permission::with('roles')->orderBy('group')->orderBy('name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('group', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($groupFilter !== '') {
            $query->where('group', $groupFilter);
        }

        $allPermissions = $query->get()->map(function ($p) {
            if (empty($p->group)) {
                $p->group = 'general';
            }

            return $p;
        });

        // Group filtered permissions strictly for Tab 1 (Permissions Directory)
        $groupedPermissions = $allPermissions->groupBy('group');

        // Unfiltered catalog strictly for Tabs 2 (Staff Allocation) & 3 (Role Defaults)
        $allGroupedPermissions = Permission::with('roles')
            ->orderBy('group')
            ->orderBy('name')
            ->get()
            ->map(function ($p) {
                if (empty($p->group)) {
                    $p->group = 'general';
                }

                return $p;
            })
            ->groupBy('group');

        // All distinct groups in system for filter / create
        $availableGroups = Permission::select('group')
            ->distinct()
            ->whereNotNull('group')
            ->where('group', '!=', '')
            ->orderBy('group')
            ->pluck('group')
            ->toArray();

        if (empty($availableGroups)) {
            $availableGroups = ['deposits', 'commissions', 'customers', 'staff', 'leads', 'ranks', 'reports', 'settings', 'general'];
        }

        // System roles with assigned permissions
        $roles = Role::with('permissions')->orderBy('id')->get();

        // Staff members for allocation
        $staffMembers = Staff::with(['branch', 'position', 'user.roles'])
            ->orderBy('name')
            ->get();

        // Currently selected staff for allocation tab (if any)
        $selectedStaffId = $request->input('staff_id');
        $selectedStaff = $selectedStaffId ? $staffMembers->firstWhere('id', (int) $selectedStaffId) : null;
        if (! $selectedStaff && $staffMembers->isNotEmpty()) {
            $selectedStaff = $staffMembers->first();
        }

        // Effective permissions for selected staff member
        $staffAssignedPerms = [];
        if ($selectedStaff) {
            $staffAssignedPerms = is_array($selectedStaff->permissions)
                ? $selectedStaff->permissions
                : ($selectedStaff->user?->permissions()->toArray() ?? []);
        }

        // Currently selected role for role allocation tab
        $selectedRoleId = $request->input('role_id');
        $selectedRole = $selectedRoleId ? $roles->firstWhere('id', (int) $selectedRoleId) : null;
        if (! $selectedRole && $roles->isNotEmpty()) {
            $selectedRole = $roles->firstWhere('slug', 'staff') ?? $roles->first();
        }

        return view('superadmin.permissions.index', compact(
            'allPermissions',
            'groupedPermissions',
            'allGroupedPermissions',
            'availableGroups',
            'roles',
            'staffMembers',
            'selectedStaff',
            'staffAssignedPerms',
            'selectedRole',
            'search',
            'groupFilter'
        ));
    }

    /**
     * Store a newly created permission (Permission add option by Super Admin).
     */
    public function store(Request $request): RedirectResponse
    {
        $rawSlug = $request->filled('slug')
            ? (string) $request->input('slug')
            : (string) $request->input('name', '');
        $normalizedSlug = Str::slug($rawSlug);

        $validator = Validator::make(
            array_merge($request->all(), ['slug' => $normalizedSlug]),
            [
                'name' => ['required', 'string', 'max:255'],
                'slug' => ['required', 'string', 'max:255', Rule::unique('permissions', 'slug')],
                'group' => ['required', 'string', 'max:100'],
                'description' => ['nullable', 'string', 'max:500'],
                'assign_roles' => ['nullable', 'array'],
                'assign_roles.*' => ['integer', 'exists:roles,id'],
            ],
            [
                'slug.required' => 'The permission slug must contain at least one letter or number.',
            ]
        );

        $validated = $validator->validate();
        $slug = $validated['slug'];
        $group = Str::lower(trim($validated['group']));

        $permission = Permission::create([
            'name' => trim($validated['name']),
            'slug' => $slug,
            'group' => $group,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
        ]);

        // Attach to selected roles if provided
        if (! empty($validated['assign_roles'])) {
            $permission->roles()->syncWithoutDetaching($validated['assign_roles']);
        }

        AuditLog::record(
            event: 'permission_created',
            description: 'Super Admin ['.auth()->user()->name."] created permission [{$permission->name}] ({$permission->slug}) in group [{$permission->group}].",
            auditable: $permission,
            newValues: $permission->only(['name', 'slug', 'group', 'description'])
        );

        return redirect()->route('superadmin.permissions.index', ['group' => $permission->group])
            ->with('success', "Permission '{$permission->name}' ({$permission->slug}) has been created successfully.");
    }

    /**
     * Update the specified permission and rewrite staff JSON allocations on slug rename.
     */
    public function update(Request $request, Permission $permission): RedirectResponse
    {
        $normalizedSlug = Str::slug((string) $request->input('slug', ''));

        $validator = Validator::make(
            array_merge($request->all(), ['slug' => $normalizedSlug]),
            [
                'name' => ['required', 'string', 'max:255'],
                'slug' => ['required', 'string', 'max:255', Rule::unique('permissions', 'slug')->ignore($permission->id)],
                'group' => ['required', 'string', 'max:100'],
                'description' => ['nullable', 'string', 'max:500'],
            ],
            [
                'slug.required' => 'The permission slug must contain at least one letter or number.',
            ]
        );

        $validated = $validator->validate();
        $oldValues = $permission->only(['name', 'slug', 'group', 'description']);
        $oldSlug = $permission->slug;
        $newSlug = $validated['slug'];

        DB::transaction(function () use ($permission, $validated, $oldSlug, $newSlug): void {
            $permission->update([
                'name' => trim($validated['name']),
                'slug' => $newSlug,
                'group' => Str::lower(trim($validated['group'])),
                'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            ]);

            if ($oldSlug !== $newSlug) {
                $this->rewriteStaffPermissionSlug($oldSlug, $newSlug);
            }
        });

        AuditLog::record(
            event: 'permission_updated',
            description: 'Super Admin ['.auth()->user()->name."] updated permission [{$permission->name}] ({$permission->slug}).",
            auditable: $permission,
            oldValues: $oldValues,
            newValues: $permission->only(['name', 'slug', 'group', 'description'])
        );

        return redirect()->route('superadmin.permissions.index')
            ->with('success', "Permission '{$permission->name}' has been updated successfully.");
    }

    /**
     * Delete the specified non-core permission and prune it from role and staff allocations.
     */
    public function destroy(Permission $permission): RedirectResponse
    {
        if (in_array($permission->slug, self::PROTECTED_CORE_SLUGS, true)) {
            return redirect()->route('superadmin.permissions.index')
                ->with('error', "Cannot delete core system permission '{$permission->slug}' because it is required by system access controls.");
        }

        $permName = $permission->name;
        $permSlug = $permission->slug;

        DB::transaction(function () use ($permission, $permSlug): void {
            $this->pruneStaffPermissionSlug($permSlug);
            $permission->roles()->detach();
            $permission->delete();
        });

        AuditLog::record(
            event: 'permission_deleted',
            description: 'Super Admin ['.auth()->user()->name."] deleted permission [{$permName}] ({$permSlug}).",
            auditable: $permission,
            oldValues: ['name' => $permName, 'slug' => $permSlug]
        );

        return redirect()->route('superadmin.permissions.index')
            ->with('success', "Permission '{$permName}' has been removed successfully.");
    }

    /**
     * Allocate granular permissions to a specific staff member.
     */
    public function allocateStaff(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'staff_id' => ['required', 'integer', 'exists:staff,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'slug')],
        ]);

        $staff = Staff::with('user')->findOrFail($validated['staff_id']);
        $oldPerms = $staff->permissions;

        $newPerms = array_values(array_unique($validated['permissions'] ?? []));

        $staff->update([
            'permissions' => $newPerms,
        ]);

        AuditLog::record(
            event: 'staff_permissions_allocated',
            description: 'Super Admin ['.auth()->user()->name."] updated permission allocation for staff [{$staff->name}] ({$staff->employee_id}). Assigned ".count($newPerms).' permissions.',
            auditable: $staff,
            oldValues: ['permissions' => $oldPerms],
            newValues: ['permissions' => $newPerms]
        );

        return redirect()->route('superadmin.permissions.index', ['staff_id' => $staff->id, 'tab' => 'staff'])
            ->with('success', "Permissions successfully allocated to staff member '{$staff->name}'.");
    }

    /**
     * Allocate default permissions to a system role.
     */
    public function allocateRole(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = Role::findOrFail($validated['role_id']);
        $newPermIds = $request->input('permissions', []);

        $role->permissions()->sync($newPermIds);

        AuditLog::record(
            event: 'role_permissions_allocated',
            description: 'Super Admin ['.auth()->user()->name."] updated default permissions for role [{$role->name}]. Total assigned: ".count($newPermIds).'.',
            auditable: $role,
            newValues: ['permission_ids' => $newPermIds]
        );

        return redirect()->route('superadmin.permissions.index', ['role_id' => $role->id, 'tab' => 'roles'])
            ->with('success', "Default permissions for role '{$role->name}' have been updated successfully.");
    }

    /**
     * Seed or re-synchronize default system permissions while excluding deprecated slugs.
     */
    public function seed(): RedirectResponse
    {
        DB::transaction(function (): void {
            $seeder = new PermissionSeeder;
            $seeder->run();

            foreach (self::DEPRECATED_SLUGS as $deprecatedSlug) {
                $deprecated = Permission::where('slug', $deprecatedSlug)->first();
                if ($deprecated) {
                    $deprecated->roles()->detach();
                    $deprecated->delete();
                }
                $this->pruneStaffPermissionSlug($deprecatedSlug);
            }
        });

        AuditLog::record(
            event: 'permissions_seeded',
            description: 'Super Admin ['.auth()->user()->name.'] seeded and synchronized standard system permissions.',
            auditable: auth()->user(),
        );

        return redirect()->route('superadmin.permissions.index')
            ->with('success', 'Standard system permissions have been successfully seeded and mapped to system roles.');
    }

    /**
     * Replace a renamed permission slug inside staff JSON permission lists.
     */
    protected function rewriteStaffPermissionSlug(string $oldSlug, string $newSlug): void
    {
        Staff::whereNotNull('permissions')->chunkById(100, function ($staffBatch) use ($oldSlug, $newSlug): void {
            foreach ($staffBatch as $staff) {
                $perms = $staff->permissions;
                if (! is_array($perms) || ! in_array($oldSlug, $perms, true)) {
                    continue;
                }

                $updated = array_values(array_unique(array_map(
                    static fn (mixed $slug): string => $slug === $oldSlug ? $newSlug : (string) $slug,
                    $perms
                )));

                $staff->update(['permissions' => $updated]);
            }
        });
    }

    /**
     * Remove a deleted or deprecated permission slug from staff JSON permission lists.
     */
    protected function pruneStaffPermissionSlug(string $removedSlug): void
    {
        Staff::whereNotNull('permissions')->chunkById(100, function ($staffBatch) use ($removedSlug): void {
            foreach ($staffBatch as $staff) {
                $perms = $staff->permissions;
                if (! is_array($perms) || ! in_array($removedSlug, $perms, true)) {
                    continue;
                }

                $updated = array_values(array_filter(
                    $perms,
                    static fn (mixed $slug): bool => $slug !== $removedSlug
                ));

                $staff->update(['permissions' => $updated]);
            }
        });
    }
}
