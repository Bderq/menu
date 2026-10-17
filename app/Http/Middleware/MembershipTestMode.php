<?php

namespace App\Http\Middleware;

use App\Services\Members\Membership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ?uyelik=<key> switches this browser into membership test mode, ?uyelik=kapat switches it off.
 * Either way the guest lands back on the clean URL so the key doesn't linger in history.
 */
class MembershipTestMode
{
    public function handle(Request $request, Closure $next): Response
    {
        $given = $request->query('uyelik');
        $key = (string) config('members.test_key');
        $cookie = config('members.test_cookie');

        if (! is_string($given) || $key === '') {
            return $next($request);
        }

        // The raw query string, not $request->query(): TrackVisitor merges tracking_* values into it.
        parse_str((string) $request->server('QUERY_STRING'), $rest);
        unset($rest['uyelik']);
        $clean = $request->url().($rest ? '?'.http_build_query($rest) : '');

        if ($given === 'kapat') {
            return redirect($clean)->withCookie(cookie()->forget($cookie));
        }

        if (hash_equals($key, $given)) {
            return redirect($clean)->withCookie(
                cookie($cookie, Membership::testToken(), 60 * 24 * (int) config('members.test_cookie_days'))
            );
        }

        return $next($request);
    }
}
