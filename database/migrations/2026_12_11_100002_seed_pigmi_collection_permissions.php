<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $pigmiPermissions = [
            [
                'slug' => 'view-pigmi',
                'name' => 'View Pigmi Collection',
                'group' => 'pigmi',
                'description' => 'View Pigmi Collection dashboard, customer accounts, and ledger history.',
            ],
            [
                'slug' => 'manage-pigmi-agents',
                'name' => 'Manage Pigmi Collection Agents & Limits',
                'group' => 'pigmi',
                'description' => 'Activate existing agents, create Pigmi collection agents, and configure agent collection limits.',
            ],
            [
                'slug' => 'manage-pigmi-customers',
                'name' => 'Manage Pigmi Customers',
                'group' => 'pigmi',
                'description' => 'Enroll existing customers into Pigmi Collection, assign agents, and manage balances.',
            ],
            [
                'slug' => 'manage-pigmi-qr',
                'name' => 'Manage Pigmi Bank QR',
                'group' => 'pigmi',
                'description' => 'Upload and configure default Bank QR code, bank name, UPI ID, and QR payment status.',
            ],
            [
                'slug' => 'verify-pigmi-payments',
                'name' => 'Verify & Reject Pigmi Payments',
                'group' => 'pigmi',
                'description' => 'Verify or reject submitted Pigmi UPI payments and update confirmed customer ledgers.',
            ],
            [
                'slug' => 'view-pigmi-reports',
                'name' => 'View & Export Pigmi Reports',
                'group' => 'pigmi',
                'description' => 'View and export daily, monthly, agent-wise, customer ledger, and UPI Pigmi reports.',
            ],
        ];

        $created = [];
        foreach ($pigmiPermissions as $item) {
            $created[$item['slug']] = Permission::updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'name' => $item['name'],
                    'group' => $item['group'],
                    'description' => $item['description'],
                ]
            );
        }

        $roleMap = [
            'super_admin' => array_keys($created),
            'admin' => ['view-pigmi', 'manage-pigmi-customers', 'verify-pigmi-payments', 'view-pigmi-reports'],
            'finance' => ['view-pigmi', 'verify-pigmi-payments', 'view-pigmi-reports'],
            'staff' => ['view-pigmi'],
        ];

        foreach ($roleMap as $roleSlug => $permSlugs) {
            $role = Role::where('slug', $roleSlug)->first();
            if (! $role) {
                continue;
            }

            $ids = collect($created)
                ->only($permSlugs)
                ->pluck('id')
                ->all();

            if (! empty($ids)) {
                $role->permissions()->syncWithoutDetaching($ids);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $slugs = [
            'view-pigmi',
            'manage-pigmi-agents',
            'manage-pigmi-customers',
            'manage-pigmi-qr',
            'verify-pigmi-payments',
            'view-pigmi-reports',
        ];
        $permissions = Permission::whereIn('slug', $slugs)->get();

        foreach ($permissions as $permission) {
            $permission->roles()->detach();
            $permission->delete();
        }
    }
};
