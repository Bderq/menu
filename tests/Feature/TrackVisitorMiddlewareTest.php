<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackVisitor;
use App\Models\Store;
use App\Models\StoreTable;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackVisitorMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

    private function store(): Store
    {
        return Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
    }

    public function test_unknown_slug_creates_no_visitor_or_visit(): void
    {
        $this->store();

        $this->withHeader('User-Agent', self::UA)->get('/.env')->assertNotFound();
        $this->withHeader('User-Agent', self::UA)->get('/wp-login.php')->assertNotFound();
        $this->withHeader('User-Agent', self::UA)->get('/phpinfo')->assertNotFound();

        $this->assertDatabaseCount('visitors', 0);
        $this->assertDatabaseCount('visits', 0);
    }

    public function test_bots_and_http_clients_are_not_tracked(): void
    {
        $this->store();

        foreach (['curl/8.7.1', 'Mozilla/5.0 (compatible; HealthCheck/1.0)', 'python-requests/2.32', 'Go-http-client/1.1', ''] as $ua) {
            $this->withHeader('User-Agent', $ua)->get('/gorukle');
        }

        $this->assertDatabaseCount('visitors', 0);
        $this->assertDatabaseCount('visits', 0);
    }

    public function test_real_menu_load_opens_visitor_and_visit_with_store_and_cookie(): void
    {
        $store = $this->store();

        $response = $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')
            ->withHeader('User-Agent', self::UA)
            ->withHeader('Referer', 'https://l.instagram.com/')
            ->get('/gorukle?utm_source=insta');

        $response->assertOk()->assertCookie(TrackVisitor::COOKIE);

        $this->assertDatabaseCount('visitors', 1);
        $this->assertDatabaseHas('visits', [
            'store_id' => $store->id,
            'referer_host' => 'l.instagram.com',
            'utm_source' => 'insta',
        ]);
    }

    public function test_same_cookie_within_session_window_reuses_visit(): void
    {
        $this->store();
        $first = $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')->withHeader('User-Agent', self::UA)->get('/gorukle');
        $uuid = $first->getCookie(TrackVisitor::COOKIE)->getValue();

        $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')->withCookie(TrackVisitor::COOKIE, $uuid)
            ->withHeader('User-Agent', self::UA)
            ->get('/gorukle');

        $this->assertDatabaseCount('visitors', 1);
        $this->assertDatabaseCount('visits', 1);
    }

    public function test_table_qr_attaches_table_to_visit(): void
    {
        $store = $this->store();
        $table = StoreTable::create(['store_id' => $store->id, 'name' => 'Masa 5', 'qr_token' => 'tok-5']);

        $this->withHeader('User-Agent', self::UA)->get('/gorukle?masa=tok-5')->assertOk();

        $this->assertDatabaseHas('visits', ['store_id' => $store->id, 'table_id' => $table->id]);
    }

    public function test_rescanning_a_different_table_updates_the_live_visit(): void
    {
        $store = $this->store();
        $a3 = StoreTable::create(['store_id' => $store->id, 'name' => 'A3', 'qr_token' => 'tok-a3']);
        $a8 = StoreTable::create(['store_id' => $store->id, 'name' => 'A8', 'qr_token' => 'tok-a8']);

        $first = $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')->withHeader('User-Agent', self::UA)->get('/gorukle?masa=tok-a3');
        $uuid = $first->getCookie(TrackVisitor::COOKIE)->getValue();
        $this->assertDatabaseHas('visits', ['store_id' => $store->id, 'table_id' => $a3->id]);

        // Same person, same live session (no cookie change), scans a second
        // table — they've physically moved, the visit should follow them.
        $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')->withCookie(TrackVisitor::COOKIE, $uuid)
            ->withHeader('User-Agent', self::UA)
            ->get('/gorukle?masa=tok-a8')
            ->assertOk();

        // Still the same session, not a new one.
        $this->assertDatabaseCount('visits', 1);
        $this->assertDatabaseHas('visits', ['store_id' => $store->id, 'table_id' => $a8->id]);
    }

    public function test_tracking_hit_without_live_visit_does_not_open_storeless_visit(): void
    {
        $store = $this->store();
        $visitor = Visitor::create(['uuid' => '0c4a6b2e-1d2f-4c3b-9a8e-123456789abc', 'last_seen_at' => now()]);
        Visit::create(['visitor_id' => $visitor->id, 'store_id' => $store->id, 'started_at' => now()->subHours(2)]);

        $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')->withCookie(TrackVisitor::COOKIE, '0c4a6b2e-1d2f-4c3b-9a8e-123456789abc')
            ->withHeader('User-Agent', self::UA)
            ->withCredentials()->postJson('/tracking/hit', ['type' => 'click', 'model' => 'Product', 'id' => 1])
            ->assertStatus(400);

        $this->assertDatabaseCount('visits', 1);
        $this->assertDatabaseCount('interactions', 0);
    }

    public function test_without_consent_visit_hangs_off_an_anonymous_visitor_with_no_identifying_data(): void
    {
        $store = $this->store();

        $this->withHeader('User-Agent', self::UA)->get('/gorukle')
            ->assertOk()->assertCookie(TrackVisitor::COOKIE);

        // Functional visitor (cookie) + one anonymous daily visitor.
        $this->assertDatabaseCount('visitors', 2);
        $functional = Visitor::where('is_anonymous', false)->first();
        $anonymous = Visitor::where('is_anonymous', true)->first();

        $this->assertNull($functional->ip_address);
        $this->assertNull($functional->user_agent);
        $this->assertNull($anonymous->ip_address);
        $this->assertNull($anonymous->user_agent);
        $this->assertNull($anonymous->fingerprint_hash);

        $visit = Visit::first();
        $this->assertSame($anonymous->id, $visit->visitor_id);
        $this->assertSame($store->id, $visit->store_id);
        $this->assertNull($visit->ip_address);
        $this->assertNull($visit->user_agent);
    }

    public function test_without_consent_same_guest_reuses_the_anonymous_visitor_and_visit(): void
    {
        $this->store();

        $first = $this->withHeader('User-Agent', self::UA)->get('/gorukle');
        $uuid = $first->getCookie(TrackVisitor::COOKIE)->getValue();

        $this->withCookie(TrackVisitor::COOKIE, $uuid)->withHeader('User-Agent', self::UA)->get('/gorukle');

        $this->assertDatabaseCount('visitors', 2);
        $this->assertDatabaseCount('visits', 1);
    }

    public function test_without_consent_tracking_hits_still_count_on_the_anonymous_visit(): void
    {
        $this->store();

        $first = $this->withHeader('User-Agent', self::UA)->get('/gorukle');
        $uuid = $first->getCookie(TrackVisitor::COOKIE)->getValue();

        $this->withCookie(TrackVisitor::COOKIE, $uuid)->withHeader('User-Agent', self::UA)
            ->withCredentials()->postJson('/tracking/hit', ['type' => 'tab', 'meta' => ['tab' => 'food']])
            ->assertOk();

        $this->assertDatabaseCount('interactions', 1);
    }

    public function test_fingerprint_is_ignored_without_consent(): void
    {
        $this->store();

        $first = $this->withHeader('User-Agent', self::UA)->get('/gorukle');
        $uuid = $first->getCookie(TrackVisitor::COOKIE)->getValue();

        $this->withCookie(TrackVisitor::COOKIE, $uuid)->withHeader('User-Agent', self::UA)
            ->withCredentials()->postJson('/tracking/fingerprint', ['hash' => 'abc123'])
            ->assertNoContent();

        $this->assertDatabaseMissing('visitors', ['fingerprint_hash' => 'abc123']);
    }

    public function test_prune_removes_old_anonymous_visitors_but_keeps_their_visits(): void
    {
        $store = $this->store();
        $old = Visitor::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'is_anonymous' => true, 'last_seen_at' => now()->subDays(16)]);
        $fresh = Visitor::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'is_anonymous' => true, 'last_seen_at' => now()->subDays(3)]);
        $visit = Visit::create(['visitor_id' => $old->id, 'store_id' => $store->id, 'started_at' => now()->subDays(16)]);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertDatabaseMissing('visitors', ['id' => $old->id]);
        $this->assertDatabaseHas('visitors', ['id' => $fresh->id]);
        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'visitor_id' => null]);
    }
}
