<?php

namespace App\Http\Middleware;

use App\Services\Members\MemberService;
use App\Services\Members\Membership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ses Ver, likes and poll votes need a logged-in member with a nickname —
 * once membership is on (`members.enforce`, or test mode for this browser). Runs after TrackVisitor, which resolves the member.
 */
class EnsureMember
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Membership::enabled($request)) {
            return $next($request);
        }

        $member = MemberService::current($request);

        if (! $member) {
            return response()->json(['message' => 'Önce giriş yapmalısın.', 'requires_member' => true], 401);
        }

        if (! $member->hasNickname()) {
            return response()->json(['message' => 'Önce bir rumuz seç.', 'requires_nickname' => true], 403);
        }

        return $next($request);
    }
}
