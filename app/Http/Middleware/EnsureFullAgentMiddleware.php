<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFullAgentMiddleware
{
    /**
     * Block Pigmi-only collection agents from accessing unrelated full-agent portal endpoints.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $agent = $request->user()?->agentProfile;

        if ($agent && $agent->isPigmiOnly()) {
            return response()->json([
                'message' => 'This collection agent account has Pigmi Collection permissions only.',
            ], 403);
        }

        return $next($request);
    }
}
