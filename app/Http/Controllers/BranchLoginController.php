<?php

namespace App\Http\Controllers;

use App\Http\Controllers\SuperAdmin\AuthController;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class BranchLoginController extends Controller
{
    /**
     * Redirect direct branch URL (/branch/{code}) to the login page.
     */
    public function redirectToLogin(string $code): RedirectResponse
    {
        return redirect()->route('branch.login', ['code' => $code]);
    }

    /**
     * Show the dedicated login page for the specified branch.
     */
    public function showLogin(Request $request, string $code): View|RedirectResponse
    {
        $branch = Branch::whereRaw('LOWER(code) = ?', [strtolower($code)])->firstOrFail();

        if (Auth::check()) {
            $user = Auth::user();
            if ($user->isSuperAdmin()) {
                return redirect()->route('superadmin.dashboard');
            }
            if ((int) $user->branch_id === (int) $branch->id) {
                if ($user->isBranchAdmin()) {
                    return redirect()->route('branch-admin.dashboard');
                }
                if ($user->isAgent()) {
                    return redirect()->route('agent.dashboard');
                }
                if ($user->isStaff()) {
                    return redirect()->route('staff.dashboard');
                }
            } else {
                return redirect()->route('welcome');
            }
        }

        $branding = AuthController::resolveSocietyBranding();

        return view('branch.auth.login', array_merge($branding, [
            'branch' => $branch,
        ]));
    }

    /**
     * Process authentication for the dedicated branch login portal.
     */
    public function login(Request $request, string $code)
    {
        $branch = Branch::whereRaw('LOWER(code) = ?', [strtolower($code)])->firstOrFail();

        $loginInput = trim((string) ($request->input('login') ?? $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $loginField = $request->has('login') ? 'login' : 'email';

        if ($loginInput === '') {
            $errors = [
                $loginField => 'Please provide your email address, user ID, or branch code.',
                'email' => 'Please provide your email address, user ID, or branch code.',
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

        if (! $branch->is_active) {
            AuditLog::record(
                event: 'login_failed',
                description: "Login attempt for [{$loginInput}] blocked: Branch [{$branch->code}] is inactive.",
                auditable: $branch
            );

            return back()
                ->withInput($request->only(['login', 'email', 'remember']))
                ->withErrors([
                    $loginField => "Branch [{$branch->name}] is currently inactive. Please contact the administrator.",
                ]);
        }

        $user = null;
        $matchedAgent = null;
        $loginType = 'email';

        // 1. Direct email match on User (case-insensitive)
        $user = User::whereRaw('LOWER(email) = ?', [strtolower($loginInput)])->first();

        // 2. Branch Code shortcut for this branch
        if (! $user && strtolower($loginInput) === strtolower($branch->code)) {
            $loginType = 'branch_code';
            $user = $branch->admins()->first()
                ?? $branch->users()->whereHas('roles', fn ($q) => $q->where('slug', 'admin'))->first();

            if (! $user && ! empty($branch->email)) {
                $user = User::whereRaw('LOWER(email) = ?', [strtolower($branch->email)])->first();
            }
        }

        // 3. Username shortcuts for Branch Admin on this specific branch
        if (! $user && in_array(strtolower($loginInput), ['admin', 'branchadmin', 'branch_admin'])) {
            $candidates = User::where('branch_id', $branch->id)
                ->whereHas('roles', fn ($q) => $q->where('slug', 'admin'))
                ->get();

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

        // 4. Staff Code / Employee ID lookup
        if (! $user) {
            $staff = Staff::where(function ($q) use ($loginInput) {
                $q->whereRaw('LOWER(staff_code) = ?', [strtolower($loginInput)])
                    ->orWhereRaw('LOWER(employee_id) = ?', [strtolower($loginInput)]);
            })->first();

            if ($staff && $staff->user) {
                $user = $staff->user;
                $loginType = 'staff_code';
            }
        }

        // 5. Agent Member Code / Agent ID lookup
        if (! $user) {
            $matchedAgent = Agent::whereRaw('LOWER(member_code) = ?', [strtolower($loginInput)])
                ->orWhereRaw('LOWER(agent_id) = ?', [strtolower($loginInput)])
                ->first();

            if ($matchedAgent) {
                $user = $matchedAgent->user ?? User::whereRaw('LOWER(email) = ?', [strtolower($matchedAgent->email)])->first();
                if ($user) {
                    $loginType = 'agent_code';
                }
            }
        }

        // 6. Super Admin username shortcuts
        if (! $user && in_array(strtolower($loginInput), ['superadmin', 'super_admin'])) {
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

        // Verify credentials strictly against user's password (allow legacy fallback only if user has no password hash)
        $passwordMatches = false;
        if ($user) {
            if (! empty($user->password) && $this->verifyPassword($password, $user->password)) {
                $passwordMatches = true;
                if (Hash::needsRehash($user->password)) {
                    $user->update(['password' => Hash::make($password)]);
                }
            } elseif (empty($user->password) && $user->isBranchAdmin() && ! empty($branch->password) && $this->verifyPassword($password, $branch->password)) {
                $passwordMatches = true;
                $user->update(['password' => Hash::make($password)]);
            } elseif (empty($user->password) && $matchedAgent && ! empty($matchedAgent->password) && $this->verifyPassword($password, $matchedAgent->password)) {
                $passwordMatches = true;
                $user->update(['password' => Hash::make($password)]);
            } elseif (empty($user->password) && $user->isAgent() && ! empty($user->agentProfile?->password) && $this->verifyPassword($password, $user->agentProfile->password)) {
                $passwordMatches = true;
                $user->update(['password' => Hash::make($password)]);
            }
        }

        if ($passwordMatches && $user && $matchedAgent && ! $matchedAgent->user_id) {
            $matchedAgent->updateQuietly(['user_id' => $user->id]);
        }

        if (! $passwordMatches || ! $user) {
            AuditLog::record(
                event: 'login_failed',
                description: "Failed login attempt for [{$loginInput}] on Branch [{$branch->code}].",
                oldValues: null,
                newValues: ['identifier' => $loginInput, 'branch' => $branch->code, 'login_type' => $loginType]
            );

            return back()
                ->withInput($request->only(['login', 'email', 'remember']))
                ->withErrors([
                    $loginField => 'These credentials do not match our records for this branch.',
                ]);
        }

        // Branch Isolation Check: Ensure non-superadmin belongs to this branch!
        if (! $user->isSuperAdmin()) {
            $userBranchId = $user->branch_id ?? $user->agentProfile?->branch_id ?? $user->staffProfile?->branch_id;

            if ((int) $userBranchId !== (int) $branch->id) {
                AuditLog::record(
                    event: 'login_failed',
                    description: "Login rejected for user [{$user->email}]: Account belongs to a different branch instead of [{$branch->code}].",
                    auditable: $user
                );

                $assignedBranchName = $user->branch?->name ?? 'another branch';

                return back()
                    ->withInput($request->only(['login', 'email', 'remember']))
                    ->withErrors([
                        $loginField => "This account is registered with {$assignedBranchName}. Please use your designated branch portal or central login.",
                    ]);
            }
        }

        // Status checks
        if ($user->isStaff() && $user->staffProfile && $user->staffProfile->status === 'inactive') {
            return back()->withInput($request->only(['login', 'email', 'remember']))->withErrors([
                $loginField => 'Your staff account is currently inactive. Please contact the administrator.',
            ]);
        }

        if ($user->isAgent() && $user->agentProfile) {
            $agentStatus = strtolower((string) $user->agentProfile->status);
            if ($agentStatus === 'pending') {
                return back()->withInput($request->only(['login', 'email', 'remember']))->withErrors([
                    $loginField => 'Your agent account is currently pending verification and acceptance by the Super Admin.',
                ]);
            }
            if ($agentStatus === 'inactive' || $agentStatus === 'rejected') {
                return back()->withInput($request->only(['login', 'email', 'remember']))->withErrors([
                    $loginField => "Your agent account is currently {$agentStatus}. Please contact the administrator.",
                ]);
            }
        }

        if ($user->hasRole('customer')) {
            return back()->withInput($request->only(['login', 'email', 'remember']))->withErrors([
                $loginField => 'Customer login access is not available.',
            ]);
        }

        if (! ($user->isAdmin() || $user->isStaff() || $user->isAgent())) {
            return back()->withInput($request->only(['login', 'email', 'remember']))->withErrors([
                $loginField => 'You do not have administrative, staff, or agent access.',
            ]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $agentProfile = $matchedAgent ?? $user->agentProfile;
        if ($agentProfile && $user->isAgent()) {
            $agentProfile->saveViewablePassword($password);
        }

        AuditLog::record(
            event: 'login',
            description: "User [{$user->name}] ({$user->email}) logged in successfully via Branch Portal [{$branch->code}] ({$branch->name}).",
            auditable: $user,
            user: $user,
            newValues: ['identifier' => $loginInput, 'branch' => $branch->code, 'login_type' => $loginType]
        );

        if ($user->isSuperAdmin()) {
            $targetRoute = route('superadmin.dashboard');
        } elseif ($user->isBranchAdmin()) {
            $targetRoute = route('branch-admin.dashboard');
        } elseif ($user->isAgent()) {
            $targetRoute = route('agent.dashboard');
        } elseif ($user->isStaff()) {
            $targetRoute = route('staff.dashboard');
        } else {
            $targetRoute = route('welcome');
        }

        return redirect()->intended($targetRoute)
            ->with('success', "Welcome to {$branch->name}, {$user->name}!");
    }

    private function verifyPassword(string $plain, string $storedHash): bool
    {
        if ($storedHash === '') {
            return false;
        }

        return password_verify($plain, $storedHash);
    }
}
