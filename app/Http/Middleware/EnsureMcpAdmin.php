<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * MCP admin endpoint guard. `User::canAccessPanel()` returns true for everyone, so panel access
 * is NOT proof of being an admin: we require a real Sanctum personal access token carrying the
 * `mcp:admin` ability AND an e-mail that is explicitly allow-listed in config('mcp_admin.allowed_emails').
 */
class EnsureMcpAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Session-authenticated users carry no (or a transient) token: never accepted here.
        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        if (! $token instanceof PersonalAccessToken || ! $token->can('mcp:admin')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $allowed = (array) config('mcp_admin.allowed_emails', []);

        if (! in_array(strtolower((string) $user->email), $allowed, true)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return $next($request);
    }
}
