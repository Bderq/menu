<?php

namespace App\Http\Middleware;

use App\Mcp\Support\McpAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the OAuth consent endpoints (/oauth/authorize GET/POST/DELETE): a logged-in user who is not allowed
 * to administer the menu (see McpAccess) gets a 403 and can neither see nor approve the consent screen.
 * Guests pass through so Passport can send them to the login screen. Other Passport routes (token) are untouched.
 */
class EnsureMcpPanelUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('passport.authorizations.*')) {
            $user = Auth::guard(config('passport.guard'))->user();

            if ($user && ! McpAccess::allows($user)) {
                abort(403, 'Bu hesabın yönetici erişimi yok.');
            }
        }

        return $next($request);
    }
}
