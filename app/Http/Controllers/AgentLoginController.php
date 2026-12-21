<?php

namespace App\Http\Controllers;

use App\Http\Controllers\SuperAdmin\AuthController;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AgentLoginController extends Controller
{
    /**
     * Redirect direct /agent URL to the common Agent Login page (or dashboard if authenticated).
     */
    public function redirectToLogin(): RedirectResponse
    {
        if (Auth::check() && Auth::user()->isAgent()) {
            $agent = Auth::user()->agentProfile;
            if ($agent && $agent->isPigmiOnly()) {
                return redirect()->route('agent.pigmi.dashboard');
            }

            return redirect()->route('agent.dashboard');
        }

        return redirect()->route('agent.login');
    }

    /**
     * Show the dedicated common login page for all Free Field agents.
     */
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user->isAgent()) {
                $agent = $user->agentProfile;
                if ($agent && $agent->isPigmiOnly()) {
                    return redirect()->route('agent.pigmi.dashboard');
                }

                return redirect()->route('agent.dashboard');
            }
            if ($user->isSuperAdmin()) {
                return redirect()->route('superadmin.dashboard');
            }
            if ($user->isBranchAdmin()) {
                return redirect()->route('branch-admin.dashboard');
            }
            if ($user->isStaff()) {
                return redirect()->route('staff.dashboard');
            }
        }

        return view('agent.auth.login', AuthController::resolveSocietyBranding());
    }

    /**
     * Authenticate an agent via the common Agent Portal login page.
     */
    public function login(Request $request): RedirectResponse
    {
        $loginInput = trim((string) ($request->input('login') ?? $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $loginField = $request->has('login') ? 'login' : 'email';

        if ($loginInput === '') {
            $errors = [
                $loginField => 'Please provide your Agent ID, Member Code, or email address.',
                'email' => 'Please provide your Agent ID, Member Code, or email address.',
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

        $user = null;
        $matchedAgent = null;
        $loginType = 'email';

        // 1. Direct email match on User (case-insensitive)
        $user = User::whereRaw('LOWER(email) = ?', [strtolower($loginInput)])->first();

        // 2. Agent Member Code / Agent ID / Email lookup (case-insensitive)
        $matchedAgent = Agent::whereRaw('LOWER(member_code) = ?', [strtolower($loginInput)])
            ->orWhereRaw('LOWER(agent_id) = ?', [strtolower($loginInput)])
            ->orWhereRaw('LOWER(email) = ?', [strtolower($loginInput)])
            ->first();

        if ($matchedAgent) {
            if (! $user) {
                $user = $matchedAgent->user ?? (! empty($matchedAgent->email)
                    ? User::whereRaw('LOWER(email) = ?', [strtolower((string) $matchedAgent->email)])->first()
                    : null);
            }
            if ($user) {
                if (! $matchedAgent->is($user->agentProfile)) {
                    $matchedAgent->updateQuietly(['user_id' => $user->id]);
                }
                if (strtolower((string) $matchedAgent->email) !== strtolower($loginInput)) {
                    $loginType = 'agent_code';
                }
            }
        }

        if ($user && ! $matchedAgent) {
            $matchedAgent = $user->agentProfile;
        }

        // Strict Agent-only portal enforcement (allow if user has agent role OR an agentProfile)
        if ($user && ! $user->isAgent()) {
            if ($matchedAgent) {
                $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
                $user->roles()->syncWithoutDetaching([$agentRole->id]);
                $user->load('roles');
            } else {
                AuditLog::record(
                    event: 'login_failed',
                    description: "Non-agent login attempt for [{$user->email}] blocked on Common Agent Portal.",
                    auditable: $user,
                    newValues: ['identifier' => $loginInput, 'login_type' => $loginType]
                );

                return back()
                    ->withInput($request->only(['login', 'email', 'remember']))
                    ->withErrors([
                        $loginField => 'This portal is exclusively for Agents. Please sign in using your designated administrative or branch portal.',
                    ]);
            }
        }

        // Verify password (User password or Agent password, creating linked User if missing)
        $passwordMatches = false;
        if ($user) {
            if ($this->verifyPassword($password, (string) $user->password)) {
                $passwordMatches = true;
                if (Hash::needsRehash((string) $user->password)) {
                    $user->update(['password' => Hash::make($password)]);
                }
            } elseif ($matchedAgent && ! empty($matchedAgent->password) && $this->verifyPassword($password, (string) $matchedAgent->password)) {
                $passwordMatches = true;
                $user->update(['password' => Hash::make($password)]);
            }
        } elseif ($matchedAgent && ! empty($matchedAgent->password) && $this->verifyPassword($password, (string) $matchedAgent->password)) {
            if (! empty($matchedAgent->email)) {
                $user = User::create([
                    'name' => $matchedAgent->name,
                    'email' => $matchedAgent->email,
                    'password' => Hash::make($password),
                    'branch_id' => $matchedAgent->branch_id,
                    'profile_image' => $matchedAgent->profile_image,
                    'email_verified_at' => now(),
                ]);
                $agentRole = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
                $user->roles()->syncWithoutDetaching([$agentRole->id]);
                $matchedAgent->updateQuietly(['user_id' => $user->id]);
                $passwordMatches = true;
            }
        }

        if (! $passwordMatches || ! $user) {
            AuditLog::record(
                event: 'login_failed',
                description: "Failed login attempt for [{$loginInput}] on Common Agent Portal.",
                newValues: ['identifier' => $loginInput, 'login_type' => $loginType]
            );

            return back()
                ->withInput($request->only(['login', 'email', 'remember']))
                ->withErrors([
                    $loginField => 'These credentials do not match our agent records.',
                ]);
        }

        // Agent account status checks
        if ($matchedAgent) {
            $agentStatus = strtolower((string) $matchedAgent->status);
            if ($agentStatus === 'pending') {
                return back()
                    ->withInput($request->only(['login', 'email', 'remember']))
                    ->withErrors([
                        $loginField => 'Your agent account is currently pending verification and acceptance by Central Administration.',
                    ]);
            }

            if ($agentStatus === 'inactive' || $agentStatus === 'rejected') {
                return back()
                    ->withInput($request->only(['login', 'email', 'remember']))
                    ->withErrors([
                        $loginField => "Your agent account is currently {$agentStatus}. Please contact Central Administration.",
                    ]);
            }
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $agentProfile = $matchedAgent ?? $user->agentProfile;
        if ($agentProfile) {
            $agentProfile->saveViewablePassword($password);
        }

        AuditLog::record(
            event: 'login',
            description: "Agent [{$user->name}] ({$user->email}) logged in successfully via Common Agent Portal.",
            auditable: $matchedAgent ?? $user,
            user: $user,
            newValues: [
                'identifier' => $loginInput,
                'login_type' => $loginType,
                'portal' => 'common_agent_portal',
            ]
        );

        if ($matchedAgent && $matchedAgent->isPigmiOnly()) {
            return redirect()->route('agent.pigmi.dashboard')
                ->with('success', "Welcome back, {$user->name}!");
        }

        return redirect()->intended(route('agent.dashboard'))
            ->with('success', "Welcome back, {$user->name}!");
    }

    private function verifyPassword(string $plain, string $storedHash): bool
    {
        if ($storedHash === '') {
            return false;
        }

        return password_verify($plain, $storedHash);
    }
}
