<?php

namespace App\Services\Members;

use Illuminate\Http\Request;

/** Whether membership (login, gates, Ses Ver, privacy text) is switched on for this request. */
class Membership
{
    public static function enabled(Request $request): bool
    {
        return (bool) config('members.enforce') || self::inTestMode($request);
    }

    /** This browser opted into the live test mode with the current test key. */
    public static function inTestMode(Request $request): bool
    {
        $cookie = $request->cookie(config('members.test_cookie'));

        return filled(config('members.test_key')) && is_string($cookie) && hash_equals(self::testToken(), $cookie);
    }

    /** Cookie value: derived from the key, so changing the key revokes every tester at once. */
    public static function testToken(): string
    {
        return hash_hmac('sha256', 'members-test-mode', (string) config('members.test_key'));
    }
}
