<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user->isSuperAdmin()) {
                return redirect()->route('superadmin.dashboard');
            }
            if ($user->isBranchAdmin()) {
                return redirect()->route('branch-admin.dashboard');
            }
            if ($user->isAgent()) {
                return redirect()->route('agent.dashboard');
            }
            if ($user->isStaff()) {
                return redirect()->route('staff.dashboard');
            }
        }

        return view('superadmin.auth.login', self::resolveSocietyBranding());
    }

    public function login(Request $request)
    {
        $loginInput = trim((string) ($request->input('login') ?? $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $loginField = $request->has('login') ? 'login' : 'email';

        if ($loginInput === '') {
            $errors = [
                $loginField => 'Please provide your email address or user ID.',
                'email' => 'Please provide your email address or user ID.',
            ];

            if ($password === '') {
                $errors['password'] = 'The password field is required.';
            }

            return back()
                ->withInput($request->only(['login', 'email', 'remember']))
                ->withErrors($errors);
        }

        $request->validate([
            'password' => ['required', 'string'],
        ]);

        // Intercept Branch Code attempts: Super Admin login does not support branch logins.
        $matchedBranch = Branch::whereRaw('LOWER(code) = ?', [strtolower($loginInput)])->first();
        if ($matchedBranch) {
            AuditLog::record(
                event: 'login_failed',
                description: "Login attempt on Super Admin portal using Branch Code [{$matchedBranch->code}]: Super Admin portal does not support branch logins.",
                auditable: $matchedBranch,
                newValues: ['identifier' => $loginInput, 'login_type' => 'branch_code']
            );

            return $this->failedLoginResponse(
                $request,
                $loginField,
                "Branch logins are not supported on the Super Admin portal. Please sign in via the {$matchedBranch->name} login portal ({$matchedBranch->login_url})."
            );
        }

        // Intercept Staff Code attempts: Super Admin login does not support staff logins.
        $matchedStaff = Staff::where(function ($q) use ($loginInput) {
            $q->whereRaw('LOWER(staff_code) = ?', [strtolower($loginInput)])
                ->orWhereRaw('LOWER(employee_id) = ?', [strtolower($loginInput)]);
        })->first();

        if ($matchedStaff) {
            $branch = $matchedStaff->branch;
            $branchUrl = $branch?->login_url;
            AuditLog::record(
                event: 'login_failed',
                description: "Login attempt on Super Admin portal using Staff Code [{$loginInput}]: Super Admin portal does not support branch staff logins.",
                auditable: $matchedStaff,
                newValues: ['identifier' => $loginInput, 'login_type' => 'staff_code']
            );

            return $this->failedLoginResponse(
                $request,
                $loginField,
                'Branch staff accounts cannot log in through the Super Admin portal. Please sign in via your designated branch login portal'.($branchUrl ? " ({$branchUrl})." : '.')
            );
        }

        // Intercept Agent Member Code / Agent ID attempts: Super Admin login does not support agent logins.
        $matchedAgent = Agent::where(function ($q) use ($loginInput) {
            $q->whereRaw('LOWER(member_code) = ?', [strtolower($loginInput)])
                ->orWhereRaw('LOWER(agent_id) = ?', [strtolower($loginInput)]);
        })->first();

        if ($matchedAgent) {
            $agentPortalUrl = route('agent.login');
            AuditLog::record(
                event: 'login_failed',
                description: "Login attempt on Super Admin portal using Agent Code [{$loginInput}]: Super Admin portal does not support agent logins.",
                auditable: $matchedAgent,
                newValues: ['identifier' => $loginInput, 'login_type' => 'agent_code']
            );

            return $this->failedLoginResponse(
                $request,
                $loginField,
                "Agent accounts cannot log in through the Super Admin portal. Please sign in via the Agent Portal ({$agentPortalUrl})."
            );
        }

        // Intercept branch admin username shortcuts
        if (in_array(strtolower($loginInput), ['branchadmin', 'branch_admin'])) {
            AuditLog::record(
                event: 'login_failed',
                description: "Login attempt on Super Admin portal using [{$loginInput}]: Super Admin portal does not support branch admin logins.",
                newValues: ['identifier' => $loginInput, 'login_type' => 'username']
            );

            return $this->failedLoginResponse(
                $request,
                $loginField,
                'Branch Admin accounts cannot log in through the Super Admin portal. Please sign in via your designated branch login portal.'
            );
        }

        $user = null;
        $loginType = 'email';

        // 1. Direct email match on User (case-insensitive)
        $user = User::whereRaw('LOWER(email) = ?', [strtolower($loginInput)])->first();

        // 2. Username shortcut for Super Admin
        if (! $user && in_array(strtolower($loginInput), ['admin', 'superadmin', 'super_admin'])) {
            $candidates = User::whereHas('roles', fn ($q) => $q->where('slug', 'super_admin'))->get();
            foreach ($candidates as $candidate) {
                if ($this->verifyPassword($password, $candidate->password)) {
                    $user = $candidate;
                    break;
                }
            }
            if (! $user) {
                $user = $candidates->first();
            }
            $loginType = 'username';
        }

        // Enforce restriction: Super Admin portal exclusively authenticates Super Admins.
        // Branch Admins, Staff, and Agents are barred from logging in here.
        if ($user && ! $user->isSuperAdmin()) {
            AuditLog::record(
                event: 'login_failed',
                description: "Login rejected for user [{$user->email}]: Super Admin portal does not support branch, staff, or agent logins.",
                auditable: $user,
                newValues: ['identifier' => $loginInput, 'login_type' => $loginType]
            );

            if ($user->isBranchAdmin()) {
                $branchUrl = $user->branch?->login_url;

                return $this->failedLoginResponse(
                    $request,
                    $loginField,
                    'Branch Admin accounts cannot log in through the Super Admin portal. Please sign in via your designated branch login portal'.($branchUrl ? " ({$branchUrl})." : '.')
                );
            }

            if ($user->isStaff()) {
                $branch = $user->branch ?? $user->staffProfile?->branch;
                $branchUrl = $branch?->login_url;

                return $this->failedLoginResponse(
                    $request,
                    $loginField,
                    'Branch staff accounts cannot log in through the Super Admin portal. Please sign in via your designated branch login portal'.($branchUrl ? " ({$branchUrl})." : '.')
                );
            }

            if ($user->isAgent()) {
                $agentPortalUrl = route('agent.login');

                return $this->failedLoginResponse(
                    $request,
                    $loginField,
                    "Agent accounts cannot log in through the Super Admin portal. Please sign in via the Agent Portal ({$agentPortalUrl})."
                );
            }

            return $this->failedLoginResponse(
                $request,
                $loginField,
                'This portal is strictly for Super Administrators. Branch, staff, and agent logins are not permitted here.'
            );
        }

        $passwordMatches = false;

        if ($user && $user->isSuperAdmin()) {
            if ($this->verifyPassword($password, $user->password)) {
                $passwordMatches = true;

                // Transparently upgrade legacy bcrypt hashes (or outdated cost
                // factors) to the currently configured algorithm (argon2id).
                if (Hash::needsRehash($user->password)) {
                    $user->update(['password' => Hash::make($password)]);
                }
            }
        }

        if (! $passwordMatches || ! $user) {
            AuditLog::record(
                event: 'login_failed',
                description: "Failed login attempt for [{$loginInput}] on Super Admin portal.",
                oldValues: null,
                newValues: ['identifier' => $loginInput, 'login_type' => $loginType]
            );

            return $this->failedLoginResponse($request, $loginField, 'These credentials do not match our records.');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        AuditLog::record(
            event: 'login',
            description: "Super Admin [{$user->name}] ({$user->email}) logged in successfully via {$loginType} [{$loginInput}].",
            auditable: $user,
            user: $user,
            newValues: ['identifier' => $loginInput, 'login_type' => $loginType]
        );

        $targetRoute = route('superadmin.dashboard');

        return redirect()->intended($targetRoute)
            ->with('success', 'Welcome back, '.$user->name.'!');
    }

    /**
     * Handle a password change request for the authenticated user.
     *
     * Flow:
     *  1. Validate: current password + new password (min 8, confirmed).
     *  2. Re-verify current password via verifyPassword() — algorithm-agnostic,
     *     works whether the stored hash is bcrypt or argon2id.
     *  3. Hash::make() produces a new argon2id hash (or bcrypt fallback).
     *  4. Sync the new hash to any legacy agent/staff profile password columns.
     *  5. Record an audit log entry.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        /** @var User $user */
        $user = Auth::user();

        // Use algorithm-agnostic verification so this works during the
        // migration window when the user's stored hash may still be bcrypt.
        if (! $this->verifyPassword($request->string('current_password')->value(), $user->password)) {
            return back()->withErrors([
                'current_password' => 'The current password you entered is incorrect.',
            ]);
        }

        // Hash::make() uses the driver resolved by config/hashing.php:
        //   argon2id (OWASP 16 MB / 2 iterations / 1 thread) on supported hosts,
        //   bcrypt (cost 12) as the automatic fallback.
        $newHash = Hash::make($request->string('password')->value());

        $user->update(['password' => $newHash]);

        // Keep profile password columns in sync (legacy schema support).
        if ($user->agentProfile) {
            $user->agentProfile->update(['password' => $newHash]);
            $user->agentProfile->saveViewablePassword($request->string('password')->value());
        }

        if ($user->staffProfile) {
            $user->staffProfile->update(['password' => $newHash]);
        }

        AuditLog::record(
            event: 'password_changed',
            description: "User [{$user->name}] ({$user->email}) changed their password.",
            auditable: $user,
            user: $user
        );

        return back()->with('success', 'Your password has been updated successfully.');
    }

    /**
     * Verify a plain-text password against a stored hash in an
     * algorithm-agnostic way.
     *
     * We deliberately bypass Hash::check() here because Laravel 13's
     * Argon2IdHasher::check() throws a RuntimeException when
     * config('hashing.verify') is true and the stored hash was created with
     * a different algorithm (e.g. bcrypt hashes that pre-date the argon2id
     * migration). PHP's own password_verify() handles bcrypt, argon2i, and
     * argon2id natively without any algorithm guard.
     *
     * Hash::make() and Hash::needsRehash() are still used for writing new
     * hashes, so every successful login silently upgrades stale hashes to
     * the currently configured driver.
     */
    private function verifyPassword(string $plain, string $storedHash): bool
    {
        if ($storedHash === '') {
            return false;
        }

        return password_verify($plain, $storedHash);
    }

    public function logout(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            AuditLog::record(
                event: 'logout',
                description: "User [{$user->name}] ({$user->email}) logged out.",
                auditable: $user,
                user: $user
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('superadmin.login')
            ->with('success', 'You have been logged out successfully.');
    }

    /**
     * Build a consistent failed login redirect preserving identifier and remember selection.
     */
    private function failedLoginResponse(Request $request, string $loginField, string $message): RedirectResponse
    {
        return back()
            ->withInput($request->only(['login', 'email', 'remember']))
            ->withErrors([
                $loginField => $message,
                'email' => $message,
            ]);
    }

    /**
     * Resolve society branding values safely from system settings.
     *
     * @return array{
     *     societyName: string,
     *     societyShortName: string,
     *     societyRegistrationNumber: ?string,
     *     societyEmail: ?string,
     *     societyPhone: ?string,
     *     societyAddress: ?string
     * }
     */
    public static function resolveSocietyBranding(): array
    {
        $defaults = [
            'societyName' => 'Pristine Agro & Allied Multi State Co-operative Society Ltd.',
            'societyShortName' => (string) config('app.name', 'PAAMCO'),
            'societyRegistrationNumber' => null,
            'societyEmail' => null,
            'societyPhone' => null,
            'societyAddress' => null,
        ];

        try {
            if (! Schema::hasTable('settings')) {
                return $defaults;
            }

            $societyName = (string) Setting::get('society.name', $defaults['societyName']);
            $shortName = Setting::get('society.short_name');

            return [
                'societyName' => $societyName !== '' ? $societyName : $defaults['societyName'],
                'societyShortName' => is_string($shortName) && trim($shortName) !== ''
                    ? trim($shortName)
                    : $defaults['societyShortName'],
                'societyRegistrationNumber' => Setting::get('society.registration_number') ?: null,
                'societyEmail' => Setting::get('society.email') ?: null,
                'societyPhone' => Setting::get('society.phone') ?: null,
                'societyAddress' => Setting::get('society.address') ?: null,
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }
}
