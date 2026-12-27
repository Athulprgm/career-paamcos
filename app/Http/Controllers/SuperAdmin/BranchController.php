<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Mail\AccountWelcomeMail;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\PasswordGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class BranchController extends Controller
{
    public function index(Request $request)
    {
        $query = Branch::query();

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active' ? 1 : 0);
        }

        $branches = $query->orderBy('name')->paginate(15)->withQueryString();

        return view('superadmin.branches.index', compact('branches'));
    }

    public function create()
    {
        return view('superadmin.branches.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:branches,code'],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => [
                'nullable',
                'email',
                'max:100',
                function ($attribute, $value, $fail): void {
                    if (empty($value)) {
                        return;
                    }
                    $existing = User::whereRaw('LOWER(email) = ?', [strtolower((string) $value)])->with('roles')->first();
                    if ($existing) {
                        $fail('This email address is already registered to an existing user account.');
                    }
                },
            ],
            'password' => ['nullable', 'string', 'min:6'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'code.regex' => 'Branch code may only contain letters, numbers, hyphens, and underscores (slashes are not allowed).',
        ]);

        $rawPassword = $request->filled('password')
            ? (string) $request->input('password')
            : PasswordGeneratorService::generate(10);

        $validated['password'] = Hash::make($rawPassword);
        $validated['is_active'] = $request->boolean('is_active', true);

        [$branch, $adminUser] = DB::transaction(function () use ($validated, $rawPassword) {
            $branch = Branch::create($validated);
            $adminUser = $this->syncBranchAdminUser($branch, $rawPassword);

            return [$branch, $adminUser];
        });

        // Dispatch Welcome Credentials Email
        $emailDispatched = false;
        $recipientEmail = ! empty($branch->email) ? $branch->email : ($adminUser->email ?? null);
        $branchLoginUrl = route('branch.login', ['code' => $branch->code]);

        if ($request->boolean('send_welcome_email', true) && ! empty($recipientEmail) && ! str_ends_with($recipientEmail, '@branch.multicred.com')) {
            try {
                Mail::to($recipientEmail)->send(new AccountWelcomeMail(
                    recipientName: $branch->name.' Administration',
                    accountType: 'Branch Admin',
                    loginEmail: $adminUser->email,
                    rawPassword: $rawPassword,
                    loginUrl: $branchLoginUrl,
                    identifier: $branch->code,
                    branchName: $branch->name,
                    roleOrRank: 'Branch Administrator',
                    customMessage: "Your dedicated branch portal has been initialized for [{$branch->name}] ({$branch->code}). You can sign in using your branch portal link ({$branchLoginUrl}), email address, or branch code."
                ));
                $emailDispatched = true;
            } catch (\Throwable $e) {
                Log::warning("Could not dispatch branch credentials email to [{$recipientEmail}]: ".$e->getMessage());
            }
        }

        AuditLog::record(
            event: 'branch_created',
            description: "Created branch [{$branch->code}] '{$branch->name}'.",
            auditable: $branch,
            newValues: $branch->only(['code', 'name', 'phone', 'email', 'is_active'])
        );

        $flashMessage = "Branch '{$branch->name}' ({$branch->code}) created successfully.";
        if ($emailDispatched) {
            $flashMessage .= " Login credentials have been emailed to {$recipientEmail}.";
        }

        return redirect()->route('superadmin.branches.index')
            ->with('success', $flashMessage)
            ->with('created_branch', [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'login_url' => $branchLoginUrl,
                'admin_email' => $adminUser->email,
            ]);
    }

    public function edit(Branch $branch)
    {
        return view('superadmin.branches.edit', compact('branch'));
    }

    public function update(Request $request, Branch $branch)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:branches,code,'.$branch->id],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => [
                'nullable',
                'email',
                'max:100',
                function ($attribute, $value, $fail) use ($branch): void {
                    if (empty($value)) {
                        return;
                    }
                    $existing = User::whereRaw('LOWER(email) = ?', [strtolower((string) $value)])->with('roles')->first();
                    if ($existing) {
                        $isOwnBranchAdmin = (int) $existing->branch_id === (int) $branch->id
                            && $existing->hasRole('admin')
                            && ! $existing->isSuperAdmin()
                            && ! $existing->isStaff()
                            && ! $existing->isAgent();
                        if (! $isOwnBranchAdmin) {
                            $fail('This email address is already registered to another user account.');
                        }
                    }
                },
            ],
            'password' => ['nullable', 'string', 'min:6'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'code.regex' => 'Branch code may only contain letters, numbers, hyphens, and underscores (slashes are not allowed).',
        ]);

        $rawPassword = $request->filled('password') ? (string) $request->input('password') : null;
        if ($rawPassword !== null) {
            $validated['password'] = Hash::make($rawPassword);
        } else {
            unset($validated['password']);
        }

        $validated['is_active'] = $request->boolean('is_active');

        $oldValues = $branch->only(['code', 'name', 'phone', 'email', 'is_active']);
        $branch->update($validated);

        $emailDispatched = false;
        if ($rawPassword !== null) {
            $adminUser = $this->syncBranchAdminUser($branch, $rawPassword);

            $recipientEmail = ! empty($branch->email) ? $branch->email : ($adminUser->email ?? null);
            if ($request->boolean('send_welcome_email') && ! empty($recipientEmail) && ! str_ends_with($recipientEmail, '@branch.multicred.com')) {
                try {
                    Mail::to($recipientEmail)->send(new AccountWelcomeMail(
                        recipientName: $branch->name.' Administration',
                        accountType: 'Branch Admin',
                        loginEmail: $adminUser->email,
                        rawPassword: $rawPassword,
                        loginUrl: route('branch.login', ['code' => $branch->code]),
                        identifier: $branch->code,
                        branchName: $branch->name,
                        roleOrRank: 'Branch Administrator',
                        customMessage: "The password for your dedicated branch portal [{$branch->name}] ({$branch->code}) has been updated. Access link: ".route('branch.login', ['code' => $branch->code])
                    ));
                    $emailDispatched = true;
                } catch (\Throwable $e) {
                    Log::warning("Could not dispatch updated branch credentials email to [{$recipientEmail}]: ".$e->getMessage());
                }
            }
        } elseif (! empty($branch->email) && $oldValues['email'] !== $branch->email) {
            // Sync email only on the dedicated branch portal admin matching the previous branch email
            $adminUser = ! empty($oldValues['email'])
                ? $branch->admins()->whereRaw('LOWER(email) = ?', [strtolower((string) $oldValues['email'])])->first()
                : null;
            if ($adminUser && ! $adminUser->isSuperAdmin() && ! $adminUser->isStaff() && ! $adminUser->isAgent()) {
                $adminUser->update(['email' => $branch->email]);
            }
        }

        AuditLog::record(
            event: 'branch_updated',
            description: "Updated branch [{$branch->code}] '{$branch->name}'.",
            auditable: $branch,
            oldValues: $oldValues,
            newValues: $branch->only(['code', 'name', 'phone', 'email', 'is_active'])
        );

        $flashMessage = 'Branch updated successfully.';
        if ($emailDispatched) {
            $flashMessage .= ' Updated credentials email has been dispatched.';
        }

        return redirect()->route('superadmin.branches.index')
            ->with('success', $flashMessage);
    }

    /**
     * Ensure a dedicated branch admin user account is provisioned or updated for the branch.
     * Never hijacks unrelated users, Super Admins, staff, agents, or admins from other branches.
     */
    protected function syncBranchAdminUser(Branch $branch, string $password): User
    {
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Branch Admin']);
        $placeholderEmail = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $branch->code)).'@branch.multicred.com';

        $user = null;
        if (! empty($branch->email)) {
            $user = $branch->admins()
                ->whereRaw('LOWER(email) = ?', [strtolower($branch->email)])
                ->with('roles')
                ->first();
        }

        if (! $user) {
            $user = $branch->admins()
                ->whereRaw('LOWER(email) = ?', [$placeholderEmail])
                ->with('roles')
                ->first();
        }

        if (! $user) {
            $user = $branch->admins()
                ->with('roles')
                ->first();
        }

        if ($user) {
            if ($user->isSuperAdmin() || $user->isStaff() || $user->isAgent() || (int) $user->branch_id !== (int) $branch->id) {
                throw ValidationException::withMessages([
                    'email' => ['Cannot update password: matched account is not a dedicated Branch Admin for this branch.'],
                ]);
            }

            $user->update([
                'password' => Hash::make($password),
                'branch_id' => $branch->id,
            ]);
            $user->roles()->syncWithoutDetaching([$adminRole->id]);

            return $user;
        }

        $adminEmail = ! empty($branch->email)
            ? strtolower(trim($branch->email))
            : $placeholderEmail;

        $existingByEmail = User::whereRaw('LOWER(email) = ?', [$adminEmail])->first();
        if ($existingByEmail) {
            throw ValidationException::withMessages([
                'email' => ['This email address is already registered to another user account.'],
            ]);
        }

        $newUser = User::create([
            'name' => $branch->name.' Admin',
            'email' => $adminEmail,
            'password' => Hash::make($password),
            'branch_id' => $branch->id,
            'email_verified_at' => now(),
        ]);

        $newUser->roles()->syncWithoutDetaching([$adminRole->id]);

        return $newUser;
    }

    public function destroy(Branch $branch)
    {
        $blockers = [];

        if ($branch->collections()->exists() || $branch->deposits()->exists() || $branch->commissions()->exists()) {
            $blockers[] = 'financial deposits/collections/commissions';
        }
        if (Schema::hasTable('collection_payments') && DB::table('collection_payments')->where('branch_id', $branch->id)->exists()) {
            $blockers[] = 'collection payments';
        }
        if ($branch->customers()->exists()) {
            $blockers[] = 'customers';
        }
        if ($branch->leads()->exists()) {
            $blockers[] = 'leads';
        }
        if ($branch->promotionRequests()->exists()) {
            $blockers[] = 'promotion requests';
        }
        if ($branch->staff()->exists()) {
            $blockers[] = 'staff';
        }
        if ($branch->agents()->exists()) {
            $blockers[] = 'agents';
        }
        if ($branch->shareAccounts()->exists() || $branch->shareTransactions()->exists()) {
            $blockers[] = 'share accounts/transactions';
        }

        $pigmiTables = [
            'pigmi_customer_accounts' => 'Pigmi customer accounts',
            'pigmi_collections' => 'Pigmi collections',
            'pigmi_customer_ledgers' => 'Pigmi ledgers',
            'deposit_collection_submissions' => 'deposit collection submissions',
            'agent_cash_settlements' => 'agent cash settlements',
            'promotion_contributions' => 'promotion contributions',
            'agent_promotion_progress' => 'promotion progress records',
            'agent_promotion_history' => 'promotion history records',
            'promotion_adjustments' => 'promotion adjustments',
        ];
        foreach ($pigmiTables as $table => $label) {
            if (Schema::hasTable($table) && DB::table($table)->where('branch_id', $branch->id)->exists()) {
                $blockers[] = $label;
            }
        }

        if (! empty($blockers)) {
            $summary = implode(', ', array_unique($blockers));

            return redirect()->route('superadmin.branches.index')
                ->with('error', "Cannot delete branch [{$branch->code}] because it has existing linked records ({$summary}). You can deactivate it instead.");
        }

        try {
            $code = $branch->code;
            $name = $branch->name;

            // Nullify branch references for remaining non-entity users associated with this branch
            User::where('branch_id', $branch->id)->update(['branch_id' => null]);

            AuditLog::record(
                event: 'branch_deleted',
                description: "Deleted branch [{$code}] '{$name}'.",
                auditable: $branch,
                oldValues: $branch->only(['code', 'name', 'phone', 'email', 'is_active'])
            );

            $branch->delete();

            return redirect()->route('superadmin.branches.index')
                ->with('success', "Branch [{$code}] '{$name}' deleted successfully.");
        } catch (\Throwable $e) {
            return redirect()->route('superadmin.branches.index')
                ->with('error', "Could not delete branch [{$branch->code}]: {$e->getMessage()}");
        }
    }

    public function toggleStatus(Branch $branch)
    {
        $branch->update(['is_active' => ! $branch->is_active]);

        $status = $branch->is_active ? 'activated' : 'deactivated';

        AuditLog::record(
            event: 'branch_status_toggled',
            description: "Branch [{$branch->code}] {$status}.",
            auditable: $branch,
            newValues: ['is_active' => $branch->is_active]
        );

        return redirect()->back()->with('success', "Branch {$status} successfully.");
    }
}
