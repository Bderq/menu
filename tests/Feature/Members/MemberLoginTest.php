<?php

namespace Tests\Feature\Members;

use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Members\Concerns\FakesGoogle;
use Tests\TestCase;

class MemberLoginTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeGoogle();
    }

    public function test_first_login_creates_member_and_asks_for_nickname(): void
    {
        $visitor = $this->device();

        $this->login($visitor)
            ->assertOk()
            ->assertExactJson(['member' => ['nickname' => null], 'needs_nickname' => true]);

        $member = Member::sole();
        $this->assertSame('1100000000001', $member->google_sub);
        $this->assertSame('Ali Veli', $member->name);
        $this->assertSame('ali@example.com', $member->email);
        $this->assertSame($member->id, $visitor->fresh()->member_id);
    }

    public function test_response_never_leaks_name_or_email(): void
    {
        $body = $this->login($this->device())->getContent();

        $this->assertStringNotContainsString('Ali', $body);
        $this->assertStringNotContainsString('example.com', $body);
    }

    public function test_second_device_of_same_account_joins_the_same_member(): void
    {
        $phone = $this->device();
        $this->login($phone)->assertOk();
        Member::sole()->update(['nickname' => 'Kaptan', 'nickname_key' => 'kaptan']);

        $tablet = $this->device();
        $this->assertNotSame($phone->id, $tablet->id);

        $this->login($tablet, ['name' => 'Ali V.'])
            ->assertOk()
            ->assertExactJson(['member' => ['nickname' => 'Kaptan'], 'needs_nickname' => false]);

        $this->assertSame(1, Member::count());
        $this->assertSame('Ali V.', Member::sole()->name);
        $this->assertSame(Member::sole()->id, $tablet->fresh()->member_id);
    }

    public function test_logout_unlinks_only_this_device(): void
    {
        $phone = $this->device();
        $tablet = $this->device();
        $this->login($phone);
        $this->login($tablet);

        $this->asDevice($phone)->postJson('/api/member/logout')->assertOk()->assertExactJson(['member' => null]);

        $this->assertNull($phone->fresh()->member_id);
        $this->assertNotNull($tablet->fresh()->member_id);
        $this->assertSame(1, Member::count());
    }

    public function test_rejects_token_for_another_app(): void
    {
        $this->login($this->device(), ['aud' => 'someone-else.apps.googleusercontent.com'])->assertStatus(422);
        $this->assertSame(0, Member::count());
    }

    public function test_rejects_expired_token(): void
    {
        $this->login($this->device(), ['exp' => time() - 3600, 'iat' => time() - 7200])->assertStatus(422);
    }

    public function test_rejects_foreign_issuer_and_unverified_email(): void
    {
        $visitor = $this->device();

        $this->login($visitor, ['iss' => 'https://evil.example.com'])->assertStatus(422);
        $this->login($visitor, ['email_verified' => false])->assertStatus(422);
        $this->assertSame(0, Member::count());
    }

    public function test_rejects_token_signed_by_another_key(): void
    {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($other, $pem);
        $forged = \Firebase\JWT\JWT::encode([
            'iss' => 'https://accounts.google.com', 'aud' => self::CLIENT_ID, 'sub' => 'x',
            'email_verified' => true, 'iat' => time(), 'exp' => time() + 3600,
        ], $pem, 'RS256', 'k1');

        $this->asDevice($this->device())
            ->postJson('/api/member/google', ['credential' => $forged, 'notice_accepted' => true])
            ->assertStatus(422);
    }

    public function test_requires_a_menu_visitor_cookie(): void
    {
        $this->defaultCookies = [];

        $this->withHeader('User-Agent', self::UA)
            ->postJson('/api/member/google', ['credential' => $this->googleToken(), 'notice_accepted' => true])
            ->assertStatus(409);
    }

    public function test_body_cannot_impersonate_a_visitor(): void
    {
        $victim = $this->device();

        // No cookie, visitor id smuggled in through the body the way tracking_* inputs are merged.
        $this->defaultCookies = [];
        $this->withHeader('User-Agent', self::UA)
            ->postJson('/api/member/google', [
                'credential' => $this->googleToken(),
                'notice_accepted' => true,
                'tracking_visitor_id' => $victim->id,
                'tracking_uuid' => $victim->uuid,
            ])
            ->assertStatus(409);

        $this->assertNull($victim->fresh()->member_id);
    }

    public function test_menu_page_still_works_without_membership(): void
    {
        $this->device();
        $this->assertSame(0, Member::count());
    }

    public function test_member_can_delete_their_account(): void
    {
        $phone = $this->device();
        $tablet = $this->device();
        $this->login($phone);
        $this->login($tablet);
        $member = Member::sole();
        $member->update(['nickname' => 'Hoca', 'nickname_key' => 'hoca']);
        $reserved = \App\Models\ReservedNickname::create(['nickname' => 'Hoca', 'nickname_key' => 'hoca', 'member_id' => $member->id]);
        $message = \App\Models\GuestMessage::create([
            'store_id' => \App\Models\Store::sole()->id, 'ip_address' => '1.1.1.1',
            'content' => 'Eski bir mesajım', 'member_id' => $member->id,
        ]);

        $this->asDevice($phone)->deleteJson('/api/member')->assertOk()->assertExactJson(['member' => null]);

        $this->assertSame(0, Member::count());
        $this->assertNull($phone->fresh()->member_id);
        $this->assertNull($tablet->fresh()->member_id);
        $this->assertNull($message->fresh()->member_id);
        // The regular's nickname goes back to being held for them.
        $this->assertNull($reserved->fresh()->member_id);
    }

    public function test_login_requires_the_privacy_notice_tick_and_records_it(): void
    {
        $visitor = $this->device();

        $this->asDevice($visitor)
            ->postJson('/api/member/google', ['credential' => $this->googleToken()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('notice_accepted');
        $this->assertSame(0, Member::count());

        $this->login($visitor)->assertOk();

        $member = Member::sole();
        $this->assertNotNull($member->privacy_notice_at);
        $this->assertSame(config('members.privacy_notice_version'), $member->privacy_notice_version);
    }
}
