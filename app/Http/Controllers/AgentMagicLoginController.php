<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AgentMagicLoginController extends Controller
{
    /**
     * Authenticate an agent via a cryptographically signed direct login link.
     */
    public function login(Request $request, Agent $agent): RedirectResponse
    {
        // 1. Verify URL signature and expiration
        if (! $request->hasValidSignature()) {
            AuditLog::record(
                event: 'agent_magic_login_failed',
                description: "Failed login link attempt for Agent [{$agent->name}] ({$agent->agent_id}): Signature is invalid or has expired.",
                auditable: $agent,
                newValues: ['ip' => $request->ip(), 'reason' => 'invalid_or_expired_signature']
            );

            return redirect()->route('login')->withErrors([
                'login' => 'This agent login link is invalid or has expired. Please contact your administrator to request a new link.',
            ]);
        }

        // 2. Verify hash integrity
        $expectedHash = sha1($agent->id.$agent->email.$agent->created_at);
        if (! hash_equals($expectedHash, (string) $request->query('hash', ''))) {
            AuditLog::record(
                event: 'agent_magic_login_failed',
                description: "Failed login link attempt for Agent [{$agent->name}] ({$agent->agent_id}): Hash verification failed.",
                auditable: $agent,
                newValues: ['ip' => $request->ip(), 'reason' => 'hash_mismatch']
            );

            return redirect()->route('login')->withErrors([
                'login' => 'This agent login link signature failed verification.',
            ]);
        }

        // 3. Verify agent account status
        if ($agent->isPending()) {
            AuditLog::record(
                event: 'agent_magic_login_failed',
                description: "Login link blocked for Agent [{$agent->name}] ({$agent->agent_id}): Account is pending Super Admin verification.",
                auditable: $agent,
                newValues: ['status' => $agent->status, 'reason' => 'account_pending']
            );

            return redirect()->route('login')->withErrors([
                'login' => "Your agent account ({$agent->name}) is pending verification and approval by Central Administration. You cannot access the portal yet.",
            ]);
        }

        if (! $agent->isActive()) {
            AuditLog::record(
                event: 'agent_magic_login_failed',
                description: "Login link blocked for Agent [{$agent->name}] ({$agent->agent_id}): Account status is {$agent->status}.",
                auditable: $agent,
                newValues: ['status' => $agent->status, 'reason' => 'account_inactive']
            );

            return redirect()->route('login')->withErrors([
                'login' => "Your agent account ({$agent->name}) is currently {$agent->status}. Please contact your administrator.",
            ]);
        }

        // 4. Ensure synced User account exists
        $user = $agent->user;
        if (! $user && ! empty($agent->email)) {
            $user = User::whereRaw('LOWER(email) = ?', [strtolower($agent->email)])->first();
        }

        $agentRole = Role::firstOrCreate(['slug' => 'agent'], [
            'name' => 'Agent',
            'description' => 'Business and commission member with Member Code, rank, upline/downline hierarchy.',
            'status' => 'active',
        ]);

        if (! $user) {
            $user = User::create([
                'name' => $agent->name,
                'email' => $agent->email,
                'password' => Hash::make(uniqid('agent_pwd_', true)),
                'branch_id' => $agent->branch_id,
                'profile_image' => $agent->profile_image,
                'email_verified_at' => now(),
            ]);
            $user->roles()->syncWithoutDetaching([$agentRole->id]);
            $agent->updateQuietly(['user_id' => $user->id]);
        } else {
            $user->roles()->syncWithoutDetaching([$agentRole->id]);
            if ((int) $agent->user_id !== (int) $user->id) {
                $agent->updateQuietly(['user_id' => $user->id]);
            }
        }

        // 5. If already logged in as this exact agent user, proceed
        if (Auth::check() && Auth::id() === $user->id) {
            return redirect()->route('agent.dashboard')->with('info', "You are currently signed in as {$agent->name}.");
        }

        // If authenticated as a different account (e.g. administrator testing link), rotate session cleanly
        if (Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        // 6. Log in the agent and regenerate session
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        // 7. Audit log the successful sign-in
        AuditLog::record(
            event: 'agent_magic_login',
            description: "Agent [{$agent->name}] ({$agent->agent_id}) signed in successfully via direct magic login link.",
            auditable: $agent,
            user: $user,
            newValues: [
                'login_type' => 'magic_link',
                'agent_id' => $agent->agent_id,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]
        );

        return redirect()->route('agent.dashboard')->with('success', "Welcome back, {$agent->name}! You have signed in successfully.");
    }
}
