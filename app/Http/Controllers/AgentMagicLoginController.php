<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class AgentMagicLoginController extends Controller
{
    /**
     * Authenticate an agent via a short-lived, single-use, cryptographically signed direct login link.
     */
    public function login(Request $request, Agent $agent): RedirectResponse
    {
        // 1. Verify URL signature and expiration (defense-in-depth alongside route 'signed' middleware)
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

        // 2. Verify nonce and keyed HMAC-SHA256 hash integrity
        $nonce = (string) $request->query('nonce', '');
        $providedHash = (string) $request->query('hash', '');
        if ($nonce === '' || strlen($nonce) < 16 || ! hash_equals($agent->magicLoginHash($nonce), $providedHash)) {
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

        $nonceCacheKey = 'magic_login_used:'.hash_hmac('sha256', $agent->id.'|'.$nonce, (string) config('app.key'));
        if (Cache::has($nonceCacheKey)) {
            AuditLog::record(
                event: 'agent_magic_login_failed',
                description: "Replayed login link blocked for Agent [{$agent->name}] ({$agent->agent_id}).",
                auditable: $agent,
                newValues: ['ip' => $request->ip(), 'reason' => 'nonce_replayed']
            );

            return redirect()->route('login')->withErrors([
                'login' => 'This agent login link has already been used. Please request a new link from your administrator.',
            ]);
        }

        $agent->loadMissing(['user.roles', 'branch']);

        // 3. Block Super Admin profiles and non-active agents
        if ($agent->isSuperAdmin()) {
            AuditLog::record(
                event: 'agent_magic_login_failed',
                description: "Magic login blocked for Super Admin profile [{$agent->agent_id}].",
                auditable: $agent,
                newValues: ['ip' => $request->ip(), 'reason' => 'super_admin_blocked']
            );

            return redirect()->route('login')->withErrors([
                'login' => 'Magic login links cannot be used for privileged administrator accounts.',
            ]);
        }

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

        if ($agent->branch_id !== null && $agent->branch && ! $agent->branch->is_active) {
            AuditLog::record(
                event: 'agent_magic_login_failed',
                description: "Login link blocked for Agent [{$agent->name}] ({$agent->agent_id}): Assigned branch is inactive.",
                auditable: $agent,
                newValues: ['branch_id' => $agent->branch_id, 'reason' => 'branch_inactive']
            );

            return redirect()->route('login')->withErrors([
                'login' => 'Your assigned branch is currently inactive. Please contact the Super Admin.',
            ]);
        }

        // 4. Require an existing, strictly agent-only linked User account (fail closed — never create with weak password or hijack by email)
        $user = $agent->user_id ? User::with('roles')->find($agent->user_id) : null;
        if (! $user || ! $user->isAgent() || $user->isAdmin() || $user->isStaff()) {
            AuditLog::record(
                event: 'agent_magic_login_failed',
                description: "Login link blocked for Agent [{$agent->name}] ({$agent->agent_id}): Missing or disallowed linked user account.",
                auditable: $agent,
                newValues: ['ip' => $request->ip(), 'reason' => 'invalid_linked_user']
            );

            return redirect()->route('login')->withErrors([
                'login' => 'No valid active agent login account is linked to this profile. Please contact your administrator.',
            ]);
        }

        // 5. If already logged in as this exact agent user, proceed
        if (Auth::check() && (int) Auth::id() === (int) $user->id) {
            $redirectRoute = $agent->isPigmiOnly() ? 'agent.pigmi.dashboard' : 'agent.dashboard';

            return redirect()->route($redirectRoute)->with('info', "You are currently signed in as {$agent->name}.");
        }

        // Never swap an active authenticated session (especially admin/super_admin) on a GET request
        if (Auth::check()) {
            $currentUser = Auth::user();
            AuditLog::record(
                event: 'agent_magic_login_blocked_session_swap',
                description: "Blocked magic login GET session swap from [{$currentUser?->email}] to Agent [{$agent->agent_id}].",
                auditable: $agent,
                user: $currentUser,
                newValues: ['ip' => $request->ip()]
            );

            return redirect()->back()->withErrors([
                'login' => 'Please sign out of your current account before opening an agent magic login link.',
            ]);
        }

        // 6. Atomically consume the single-use nonce before establishing the session
        if (! Cache::add($nonceCacheKey, true, now()->addMinutes(Agent::MAGIC_LOGIN_EXPIRY_MINUTES + 10))) {
            return redirect()->route('login')->withErrors([
                'login' => 'This agent login link has already been used. Please request a new link from your administrator.',
            ]);
        }

        // 7. Log in the agent without persistent remember-me cookie and regenerate session
        Auth::login($user, remember: false);
        $request->session()->regenerate();

        // 8. Audit log the successful sign-in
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

        $redirectRoute = $agent->isPigmiOnly() ? 'agent.pigmi.dashboard' : 'agent.dashboard';

        return redirect()->route($redirectRoute)->with('success', "Welcome back, {$agent->name}! You have signed in successfully.");
    }
}
