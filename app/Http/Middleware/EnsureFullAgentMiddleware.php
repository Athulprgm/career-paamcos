<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFullAgentMiddleware
{
    /**
     * Block orphaned, inactive, branch-disabled, and Pigmi-only collection agents
     * from accessing full-agent portal endpoints.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $agent = $user?->agentProfile;

        if (! $agent) {
            return response()->json([
                'status' => 'inactive',
                'message' => 'Unauthorized access: No agent profile linked to this account.',
            ], 403);
        }

        if (! $agent->isActive()) {
            return response()->json([
                'status' => strtolower((string) ($agent->status ?? 'inactive')),
                'message' => 'Your agent account is currently '.strtolower((string) ($agent->status ?? 'inactive')).'.',
            ], 403);
        }

        if ($agent->branch_id !== null && ! $user?->isSuperAdmin() && $agent->branch && ! $agent->branch->is_active) {
            return response()->json([
                'status' => 'inactive',
                'message' => 'Your assigned branch is currently inactive. Please contact the Super Admin.',
            ], 403);
        }

        if ($agent->isPigmiOnly()) {
            return response()->json([
                'message' => 'This collection agent account has Pigmi Collection permissions only.',
            ], 403);
        }

        return $next($request);
    }
}
