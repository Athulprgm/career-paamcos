<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AgentMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check()) {
            return redirect()->route('agent.login')
                ->with('error', 'Please log in to access the Agent Portal.');
        }

        $user = auth()->user();

        // Must have agent role
        if (! $user->isAgent()) {
            abort(403, 'Access denied. Agent privileges required.');
        }

        $agent = $user->agentProfile;
        if (! $agent) {
            abort(403, 'Access denied. No agent profile linked to this account.');
        }

        // Terminate session immediately if the assigned branch has been deactivated
        $branch = ! $user->isSuperAdmin()
            ? ($user->branch_id !== null ? $user->branch : ($agent->branch_id !== null ? $agent->branch : null))
            : null;
        if ($branch && ! $branch->is_active) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Your assigned branch is currently inactive. Please contact the Super Admin.',
                ], 403);
            }

            return redirect()->route('agent.login')
                ->with('error', 'Your assigned branch is currently inactive. Please contact the Super Admin.');
        }

        if (! $agent->isActive()) {
            if ($agent->isPending()) {
                abort(403, 'Access denied. Your agent account is pending verification and acceptance by the Super Admin.');
            }

            abort(403, 'Access denied. Your agent account is currently inactive.');
        }

        // Separate Pigmi-only collection agents from full-agent web modules
        if ($agent->isPigmiOnly() && ! $request->routeIs('agent.pigmi.*', 'agent.notifications*', 'agent.support.*')) {
            return redirect()->route('agent.pigmi.dashboard');
        }

        // Agents are free-field agents and do not require a particular branch assignment

        return $next($request);
    }
}
