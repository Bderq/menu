<?php

namespace Tests\Feature\Members;

use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Members\Concerns\FakesGoogle;
use Tests\TestCase;

class MenuMemberPropsTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeGoogle();
    }

    public function test_guest_gets_no_member_and_membership_flag_off_by_default(): void
    {
        $visitor = $this->device();

        $this->asDevice($visitor)->get('/gorukle')->assertInertia(fn (Assert $page) => $page
            ->where('member', null)
            ->where('membership.enabled', false)
            ->where('membership.googleClientId', self::CLIENT_ID));
    }

    public function test_logged_in_member_gets_only_their_nickname(): void
    {
        config(['members.enforce' => true]);
        $visitor = $this->device();
        $this->login($visitor);
        Member::sole()->update(['nickname' => 'Kaptan', 'nickname_key' => 'kaptan']);

        $response = $this->asDevice($visitor)->get('/gorukle');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('member', ['nickname' => 'Kaptan'])
            ->where('membership.enabled', true));
        $this->assertStringNotContainsString('ali@example.com', $response->getContent());
    }
}
