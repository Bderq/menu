<?php

namespace App\Http\Middleware;

use App\Mcp\Support\McpAccess;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken as PassportAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * MCP admin endpoint guard. Two ways in, both need a real token (a session or transient/cookie token is never enough):
 *  - OAuth (Passport) access token carrying the `mcp:use` scope — claude.ai / mobile connector / any MCP client;
 *  - Sanctum personal access token with ability `mcp:admin` (php artisan mcp:token) — header-capable clients such as Claude Code.
 * The user must also be a panel user (User::canAccessPanel) and, when MCP_ADMIN_EMAILS is set, be on that list.
 */
class EnsureMcpAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        $tokenOk = match (true) {
            $token instanceof PassportAccessToken => ! $token->transient() && $token->can('mcp:use'),
            $token instanceof PersonalAccessToken => $token->can('mcp:admin'),
            default => false,
        };

        if (! $tokenOk || ! McpAccess::allows($user)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return $next($request);
    }
}
