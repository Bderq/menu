<?php

namespace Tests\Feature\Members;

use App\Models\GuestMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Members\Concerns\FakesGoogle;
use Tests\TestCase;

class MembershipTestModeTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    private const KEY = 'gizli-test-anahtari-123';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->fakeGoogle();
        config(['members.enforce' => false, 'members.test_key' => self::KEY]);
    }

    public function test_right_key_sets_cookie_and_redirects_to_clean_url(): void
    {
        $this->device();

        $response = $this->withHeader('User-Agent', self::UA)->get('/gorukle?masa=abc&uyelik='.self::KEY);

        $this->assertStringEndsWith('/gorukle?masa=abc', $response->assertRedirect()->headers->get('Location'));
        $response->assertCookie('qr_member_test');
    }

    public function test_wrong_key_does_nothing(): void
    {
        $this->device();

        $this->withHeader('User-Agent', self::UA)->get('/gorukle?uyelik=yanlis')
            ->assertOk()
            ->assertCookieMissing('qr_member_test');
    }

    public function test_tester_gets_membership_everyone_else_does_not(): void
    {
        $tester = $this->device();
        $guest = $this->device();
        $token = \App\Services\Members\Membership::testToken();

        $this->asDevice($tester)->withCookie('qr_member_test', $token)->get('/gorukle')
            ->assertInertia(fn (Assert $page) => $page->where('membership.enabled', true));
        $this->asDevice($tester)->withCookie('qr_member_test', $token)
            ->postJson('/api/gorukle/message', ['content' => 'TEST mesajı, lütfen yok sayın'])
            ->assertStatus(401);
        $this->withCookie('qr_member_test', $token)->get('/gizlilik')->assertSee('Google ile giriş');

        $this->asDevice($guest)->get('/gorukle')
            ->assertInertia(fn (Assert $page) => $page->where('membership.enabled', false));
        $this->asDevice($guest)->postJson('/api/gorukle/message', ['content' => 'Normal misafir mesajı burada'])
            ->assertCreated();
        $this->get('/gizlilik')->assertDontSee('Google ile giriş');

        $this->assertSame(1, GuestMessage::count());
    }

    public function test_changing_or_clearing_the_key_revokes_testers(): void
    {
        $tester = $this->device();
        $token = \App\Services\Members\Membership::testToken();

        config(['members.test_key' => 'yeni-anahtar']);
        $this->asDevice($tester)->withCookie('qr_member_test', $token)->get('/gorukle')
            ->assertInertia(fn (Assert $page) => $page->where('membership.enabled', false));

        config(['members.test_key' => null]);
        $this->asDevice($tester)->withCookie('qr_member_test', 'anything')->get('/gorukle?uyelik=kapat')
            ->assertOk(); // test mode disabled entirely: the parameter is just ignored
    }

    public function test_kapat_removes_the_cookie(): void
    {
        $this->device();

        $response = $this->withHeader('User-Agent', self::UA)->get('/gorukle?uyelik=kapat');

        $this->assertStringEndsWith('/gorukle', $response->assertRedirect()->headers->get('Location'));
        $response->assertCookieExpired('qr_member_test');
    }
}
