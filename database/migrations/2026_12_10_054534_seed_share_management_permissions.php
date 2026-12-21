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

        $sharePermissions = [
            [
                'slug' => 'view-shares',
                'name' => 'View Shareholding & Transactions',
                'group' => 'shares',
                'description' => 'View shareholder accounts, share balances, certificates, receipts, and purchase history.',
            ],
            [
                'slug' => 'create-shares',
                'name' => 'Record Share Purchases',
                'group' => 'shares',
                'description' => 'Allocate initial and additional shares and record share purchase payments.',
            ],
            [
                'slug' => 'verify-shares',
                'name' => 'Verify Share Payments',
                'group' => 'shares',
                'description' => 'Execute Level-1 verification of share purchase payments and references.',
            ],
            [
                'slug' => 'approve-shares',
                'name' => 'Approve Share Allotments',
                'group' => 'shares',
                'description' => 'Authorize verified share purchases, issue digital certificates, or reject requests.',
            ],
            [
                'slug' => 'manage-shares',
                'name' => 'Manage Share Module',
                'group' => 'shares',
                'description' => 'Full operational management of shareholder records, certificates, and share capital reports.',
            ],
        ];

        $created = [];
        foreach ($sharePermissions as $item) {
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
            'admin' => array_keys($created),
            'finance' => ['view-shares', 'verify-shares', 'approve-shares'],
            'staff' => ['view-shares', 'create-shares', 'verify-shares'],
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

        $slugs = ['view-shares', 'create-shares', 'verify-shares', 'approve-shares', 'manage-shares'];
        $permissions = Permission::whereIn('slug', $slugs)->get();

        foreach ($permissions as $permission) {
            $permission->roles()->detach();
            $permission->delete();
        }
    }
};
