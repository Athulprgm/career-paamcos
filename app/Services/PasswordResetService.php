<?php

namespace App\Services;

use App\Mail\ResetPasswordMail;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetService
{
    /**
     * Check whether an email address is syntactically valid and deliverable
     * (excluding synthetic local-only @pigmi.local placeholders).
     */
    public function isDeliverableEmail(?string $email): bool
    {
        if (! is_string($email)) {
            return false;
        }

        $trimmed = trim($email);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        return ! str_ends_with(strtolower($trimmed), '@pigmi.local');
    }

    /**
     * Resolve an agent user account for the mobile Agent API forgot-password flow.
     *
     * @return array{user: ?User, agent: ?Agent, missing_email: bool}
     */
    public function resolveAgentUserForIdentifier(string $identifier): array
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return ['user' => null, 'agent' => null, 'missing_email' => false];
        }

        $lower = strtolower($trimmed);
        $digits = preg_replace('/\D+/', '', $trimmed) ?: '';

        $agent = Agent::where(function ($query) use ($lower, $trimmed, $digits): void {
            $query->whereRaw('LOWER(agent_id) = ?', [$lower])
                ->orWhereRaw('LOWER(member_code) = ?', [$lower])
                ->orWhereRaw('LOWER(email) = ?', [$lower])
                ->orWhere('phone', $trimmed);

            if (strlen($digits) >= 7) {
                $query->orWhere('phone', $digits);
            }
        })->first();

        $user = User::whereRaw('LOWER(email) = ?', [$lower])->first();

        if (($user && $user->isSuperAdmin()) || ($agent && $agent->isSuperAdmin())) {
            return ['user' => null, 'agent' => null, 'missing_email' => false];
        }

        if (! $agent && $user) {
            $profile = $user->agentProfile;
            if ($profile && ! $profile->isSuperAdmin()) {
                $agent = $profile;
            }
        }

        if (! $agent && (! $user || ! $user->isAgent())) {
            return ['user' => null, 'agent' => null, 'missing_email' => false];
        }

        if ($agent) {
            $targetEmail = $this->isDeliverableEmail($agent->email)
                ? strtolower(trim((string) $agent->email))
                : ($this->isDeliverableEmail($user?->email) ? strtolower(trim((string) $user?->email)) : null);

            if ($targetEmail === null) {
                return ['user' => null, 'agent' => $agent, 'missing_email' => true];
            }

            $user = $this->ensureUserForAgent($agent, $targetEmail, $user);

            return ['user' => $user, 'agent' => $agent, 'missing_email' => false];
        }

        if (! $this->isDeliverableEmail($user->email)) {
            return ['user' => null, 'agent' => null, 'missing_email' => true];
        }

        return ['user' => $user, 'agent' => null, 'missing_email' => false];
    }

    /**
     * Resolve any portal user (Super Admin, Branch Admin, Staff, or Agent)
     * by email, username shortcut, branch code, staff code, or agent code.
     */
    public function resolvePortalUserForIdentifier(string $identifier): ?User
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        $normalized = strtolower($trimmed);

        // 1. Direct email lookup
        $user = User::whereRaw('LOWER(email) = ?', [$normalized])->first();
        if ($user) {
            if ($this->isDeliverableEmail($user->email)) {
                return $user;
            }

            $agentProfile = $user->agentProfile;
            if ($agentProfile && $this->isDeliverableEmail($agentProfile->email)) {
                return $this->ensureUserForAgent($agentProfile, strtolower(trim((string) $agentProfile->email)), $user);
            }
        }

        // 2. Super admin username shortcut
        if (in_array($normalized, ['admin', 'superadmin', 'super_admin'], true)) {
            $superAdmin = User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->first();

            return ($superAdmin && $this->isDeliverableEmail($superAdmin->email)) ? $superAdmin : null;
        }

        // 3. Branch admin username shortcut
        if (in_array($normalized, ['branchadmin', 'branch_admin'], true)) {
            $branchAdmin = User::whereHas('roles', fn ($q) => $q->where('slug', 'admin'))
                ->whereNotNull('branch_id')
                ->first();

            return ($branchAdmin && $this->isDeliverableEmail($branchAdmin->email)) ? $branchAdmin : null;
        }

        // 4. Branch code lookup
        $branch = Branch::whereRaw('LOWER(code) = ?', [$normalized])->first();
        if ($branch) {
            $branchAdmin = $branch->admins()->first()
                ?? $branch->users()->whereHas('roles', fn ($q) => $q->where('slug', 'admin'))->first();

            if ($branchAdmin && $this->isDeliverableEmail($branchAdmin->email)) {
                return $branchAdmin;
            }

            if ($this->isDeliverableEmail($branch->email)) {
                $branchUser = User::whereRaw('LOWER(email) = ?', [strtolower(trim((string) $branch->email))])->first();

                return ($branchUser && $this->isDeliverableEmail($branchUser->email)) ? $branchUser : null;
            }
        }

        // 5. Staff code / Employee ID lookup
        $staff = Staff::whereRaw('LOWER(staff_code) = ?', [$normalized])
            ->orWhereRaw('LOWER(employee_id) = ?', [$normalized])
            ->first();
        if ($staff && $staff->user && $this->isDeliverableEmail($staff->user->email)) {
            return $staff->user;
        }

        // 6. Agent code / Agent ID / Agent email lookup (auto-provisioning linked User if absent)
        $agent = Agent::whereRaw('LOWER(member_code) = ?', [$normalized])
            ->orWhereRaw('LOWER(agent_id) = ?', [$normalized])
            ->orWhereRaw('LOWER(email) = ?', [$normalized])
            ->first();

        if ($agent) {
            $existingUser = $agent->user;
            $targetEmail = $this->isDeliverableEmail($agent->email)
                ? strtolower(trim((string) $agent->email))
                : ($this->isDeliverableEmail($existingUser?->email) ? strtolower(trim((string) $existingUser?->email)) : null);

            if ($targetEmail !== null) {
                return $this->ensureUserForAgent($agent, $targetEmail, $existingUser);
            }
        }

        return null;
    }

    /**
     * Ensure a User record exists and is linked with the Agent role for password reset delivery.
     */
    public function ensureUserForAgent(Agent $agent, string $deliverableEmail, ?User $existingUser = null): User
    {
        $normalizedEmail = strtolower(trim($deliverableEmail));

        $user = $existingUser
            ?? $agent->user
            ?? User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

        $agentRole = Role::firstOrCreate(
            ['slug' => 'agent'],
            ['name' => 'Agent', 'status' => 'active']
        );

        if (! $user) {
            $user = User::create([
                'name' => $agent->name,
                'email' => $normalizedEmail,
                'password' => Hash::make(Str::random(32)),
                'branch_id' => $agent->branch_id,
                'profile_image' => $agent->profile_image,
                'email_verified_at' => now(),
            ]);
        } elseif (! $this->isDeliverableEmail($user->email)) {
            $collision = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->where('id', '!=', $user->id)
                ->exists();
            if (! $collision) {
                $user->forceFill(['email' => $normalizedEmail])->save();
            }
        }

        $user->roles()->syncWithoutDetaching([$agentRole->id]);
        $user->unsetRelation('roles');

        if ((int) $agent->user_id !== (int) $user->id) {
            $agent->updateQuietly(['user_id' => $user->id]);
        }

        return $user;
    }

    /**
     * Generate a reset token, send the ResetPasswordMail, and write an audit entry.
     */
    public function sendResetLink(
        User $user,
        string $identifier,
        ?string $portal = null,
        ?string $branchCode = null,
        ?Agent $auditableAgent = null,
    ): void {
        $token = Password::broker()->createToken($user);

        $routeParams = [
            'token' => $token,
            'email' => $user->email,
        ];

        if ($portal === 'agent') {
            $routeParams['portal'] = 'agent';
        } elseif ($portal === 'branch' && is_string($branchCode) && trim($branchCode) !== '') {
            $routeParams['portal'] = 'branch';
            $routeParams['branch'] = trim($branchCode);
        }

        $resetUrl = route('password.reset', $routeParams);

        $user->loadMissing('roles');
        Mail::to($user->email)->send(new ResetPasswordMail($user, $token, $resetUrl));

        AuditLog::record(
            event: 'password_reset_requested',
            description: "Password reset link sent to [{$user->email}] for identifier [{$identifier}].",
            auditable: $auditableAgent ?? $user,
            user: $user
        );
    }

    /**
     * Complete a password reset using a broker token and synchronize linked profiles.
     */
    public function resetPassword(User $user, string $token, string $newPassword): bool
    {
        if (! Password::broker()->tokenExists($user, $token)) {
            return false;
        }

        $newHash = Hash::make($newPassword);

        DB::transaction(function () use ($user, $newHash, $newPassword): void {
            $user->forceFill([
                'password' => $newHash,
                'remember_token' => Str::random(60),
            ])->save();

            $agentProfile = $user->agentProfile
                ?? Agent::whereRaw('LOWER(email) = ?', [strtolower((string) $user->email)])->first();

            if ($agentProfile) {
                if ((int) $agentProfile->user_id !== (int) $user->id) {
                    $agentProfile->updateQuietly(['user_id' => $user->id]);
                }
                $agentProfile->update(['password' => $newHash]);
                $agentProfile->saveViewablePassword($newPassword);
            }

            if ($user->staffProfile) {
                $user->staffProfile->update(['password' => $newHash]);
            }

            $user->tokens()->delete();
            Password::broker()->deleteToken($user);
        });

        AuditLog::record(
            event: 'password_reset_completed',
            description: "User [{$user->name}] ({$user->email}) successfully reset their password via email link.",
            auditable: $user,
            user: $user
        );

        return true;
    }
}
