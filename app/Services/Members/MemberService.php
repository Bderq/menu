<?php

namespace App\Services\Members;

use App\Http\Middleware\TrackVisitor;
use App\Models\Member;
use App\Models\PollVote;
use App\Models\Visitor;
use App\Models\Vote;
use App\Services\SongVoteService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

class MemberService
{
    /** This device's functional visitor, as resolved by TrackVisitor from the cookie. */
    public static function visitor(Request $request): ?Visitor
    {
        return $request->attributes->get(TrackVisitor::VISITOR_ATTRIBUTE);
    }

    /** The member logged in on this device, or null. */
    public static function current(Request $request): ?Member
    {
        return self::visitor($request)?->member;
    }

    /**
     * Same as current(), straight from the cookie, for code that runs before TrackVisitor:
     * rate limiters (the framework sorts `throttle` ahead of route-group middleware) and
     * the 10s now-playing poll, which skips TrackVisitor altogether.
     */
    public static function fromCookie(Request $request): ?Member
    {
        return app(SongVoteService::class)->visitorFromRequest($request)?->member;
    }

    /**
     * Find or create the member for a verified Google account and log this device in.
     *
     * @param  array{sub: string, email: ?string, name: ?string}  $google
     */
    public function loginWithGoogle(array $google, Visitor $visitor): Member
    {
        $attributes = [
            'name' => $google['name'],
            'email' => $google['email'],
            'last_seen_at' => now(),
            // Ticked on this very login (the endpoint refuses without it).
            'privacy_notice_at' => now(),
            'privacy_notice_version' => config('members.privacy_notice_version'),
        ];

        try {
            $member = Member::updateOrCreate(['google_sub' => $google['sub']], $attributes);
        } catch (UniqueConstraintViolationException) {
            // Two devices of the same person logging in at the same moment.
            $member = tap(Member::where('google_sub', $google['sub'])->firstOrFail())->update($attributes);
        }

        $visitor->update(['member_id' => $member->id]);
        $this->adoptDeviceHistory($member, $visitor);

        return $member;
    }

    /**
     * Likes and poll votes this device made before logging in become the member's,
     * except where the member already has one of their own (one per product / per poll).
     */
    private function adoptDeviceHistory(Member $member, Visitor $visitor): void
    {
        Vote::where('visitor_id', $visitor->id)
            ->whereNull('member_id')
            ->whereNotIn('product_id', Vote::where('member_id', $member->id)->select('product_id'))
            ->update(['member_id' => $member->id]);

        PollVote::where('visitor_id', $visitor->id)
            ->whereNull('member_id')
            ->whereNotIn('poll_id', PollVote::where('member_id', $member->id)->select('poll_id'))
            ->update(['member_id' => $member->id]);
    }

    public function logout(Visitor $visitor): void
    {
        $visitor->update(['member_id' => null]);
    }

    /** What the menu frontend may know about a member: never name, email or phone. */
    public static function publicPayload(?Member $member): ?array
    {
        return $member ? ['nickname' => $member->nickname] : null;
    }
}
