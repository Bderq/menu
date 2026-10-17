<?php

namespace Tests\Feature;

use App\Filament\Widgets\SongVoteTable;
use App\Http\Middleware\TrackVisitor;
use App\Jobs\SendSongDislikeAlert;
use App\Models\SongVote;
use App\Models\Store;
use App\Models\User;
use App\Models\Visitor;
use App\Services\SongVoteService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SongVoteTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

    private const KEY = 'isrc:TRABC2400001';

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $this->store->forceFill([
            'spotify_client_id' => 'id',
            'spotify_client_secret' => 'secret',
            'spotify_refresh_token' => 'refresh',
        ])->save();

        $this->playing();
    }

    /** Fake Spotify: the given item is what's currently playing (null = nothing plays). */
    private function playing(?array $item = null, bool $default = true): void
    {
        $item = $default && $item === null
            ? $this->item('sp1', 'Sarı Gelin', 'Ahmet Kaya', 'TRABC2400001')
            : $item;

        Cache::flush(); // token + 10s now-playing cache

        // Http::fake() stubs stack and the first match wins, so start clean to re-fake.
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake([
            'accounts.spotify.com/*' => Http::response(['access_token' => 'tok']),
            'api.spotify.com/v1/me/player/currently-playing' => $item
                ? Http::response(['item' => $item, 'progress_ms' => 1000])
                : Http::response('', 204),
            'api.spotify.com/v1/me/player/recently-played*' => Http::response(['items' => []]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
    }

    private function item(string $id, string $name, string $artist, ?string $isrc): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'artists' => [['name' => $artist]],
            'album' => ['name' => 'Album', 'images' => []],
            'duration_ms' => 200000,
            'external_ids' => $isrc ? ['isrc' => $isrc] : [],
            'external_urls' => ['spotify' => "https://open.spotify.com/track/{$id}"],
        ];
    }

    private function visitor(): Visitor
    {
        return Visitor::create(['uuid' => (string) Str::uuid(), 'last_seen_at' => now()]);
    }

    private function vote(Visitor $visitor, int $vote, string $key = self::KEY)
    {
        return $this->withCredentials()->withCookie(TrackVisitor::COOKIE, $visitor->uuid)
            ->withHeader('User-Agent', self::UA)
            ->postJson('/api/gorukle/song-vote', ['track_key' => $key, 'vote' => $vote]);
    }

    public function test_like_switch_and_clear_keep_one_row_per_visitor(): void
    {
        $v = $this->visitor();

        $this->vote($v, 1)->assertOk()->assertJson(['track_key' => self::KEY, 'likes' => 1, 'dislikes' => 0, 'my_vote' => 1]);
        $this->vote($v, -1)->assertOk()->assertJson(['likes' => 0, 'dislikes' => 1, 'my_vote' => -1]);
        $this->assertSame(1, SongVote::count());

        $this->vote($v, 0)->assertOk()->assertJson(['likes' => 0, 'dislikes' => 0, 'my_vote' => 0]);
        $this->assertSame(0, SongVote::count());
    }

    public function test_votes_from_different_visitors_add_up(): void
    {
        $this->vote($this->visitor(), 1);
        $this->vote($this->visitor(), 1);
        $this->vote($this->visitor(), -1)->assertJson(['likes' => 2, 'dislikes' => 1]);
    }

    public function test_vote_for_a_track_that_is_not_playing_is_rejected_with_current_state(): void
    {
        $v = $this->visitor();

        $this->vote($v, 1, 'isrc:SOMETHINGELSE')
            ->assertStatus(409)
            ->assertJson(['track_key' => self::KEY, 'my_vote' => 0]);

        $this->assertSame(0, SongVote::count());
    }

    public function test_nothing_playing_rejects_votes(): void
    {
        $this->playing(default: false);

        $this->vote($this->visitor(), 1)->assertStatus(409)->assertJson(['track_key' => null]);
        $this->assertSame(0, SongVote::count());
    }

    public function test_request_without_a_visitor_cookie_is_rejected(): void
    {
        $this->withHeader('User-Agent', self::UA)
            ->postJson('/api/gorukle/song-vote', ['track_key' => self::KEY, 'vote' => 1])
            ->assertStatus(400);

        // A client-supplied id is never trusted.
        $v = $this->visitor();
        $this->withHeader('User-Agent', self::UA)
            ->postJson('/api/gorukle/song-vote', ['track_key' => self::KEY, 'vote' => 1, 'tracking_visitor_id' => $v->id, 'tracking_uuid' => $v->uuid])
            ->assertStatus(400);

        $this->assertSame(0, SongVote::count());
    }

    public function test_vote_payload_is_validated(): void
    {
        $v = $this->visitor();

        $this->vote($v, 5)->assertStatus(422);
        $this->withCredentials()->withCookie(TrackVisitor::COOKIE, $v->uuid)->withHeader('User-Agent', self::UA)
            ->postJson('/api/gorukle/song-vote', ['vote' => 1])->assertStatus(422);
    }

    public function test_now_playing_reports_counts_and_my_vote(): void
    {
        $mine = $this->visitor();
        $this->vote($mine, 1);
        $this->vote($this->visitor(), -1);

        $this->withCredentials()->withCookie(TrackVisitor::COOKIE, $mine->uuid)
            ->getJson('/api/gorukle/now-playing')
            ->assertOk()
            ->assertJson(['track_key' => self::KEY, 'track' => 'Sarı Gelin', 'likes' => 1, 'dislikes' => 1, 'my_vote' => 1]);

        // A guest without the cookie sees the counts but no vote of their own
        // (cookies set with withCookie() stick to the test client until cleared).
        $this->defaultCookies = [];
        $this->getJson('/api/gorukle/now-playing')->assertJson(['likes' => 1, 'dislikes' => 1, 'my_vote' => 0]);

        // A garbage cookie must not blow up the polled endpoint.
        $this->withCredentials()->withCookie(TrackVisitor::COOKIE, 'not-a-uuid')->getJson('/api/gorukle/now-playing')->assertOk();
    }

    public function test_votes_persist_when_the_song_comes_back_later(): void
    {
        $v = $this->visitor();
        $this->vote($v, 1);

        $this->playing($this->item('sp2', 'Başka Şarkı', 'Biri', 'TRZZZ0000001'));
        $this->getJson('/api/gorukle/now-playing')->assertJson(['likes' => 0, 'dislikes' => 0]);

        $this->playing();
        $this->travel(31)->days();
        $this->withCredentials()->withCookie(TrackVisitor::COOKIE, $v->uuid)->getJson('/api/gorukle/now-playing')
            ->assertJson(['likes' => 1, 'my_vote' => 1]);
    }

    public function test_releases_of_the_same_recording_share_votes_via_isrc(): void
    {
        $this->vote($this->visitor(), 1);

        // Remaster: different Spotify id, same ISRC.
        $this->playing($this->item('sp-remaster', 'Sarı Gelin (Remastered)', 'Ahmet Kaya', 'trabc2400001'));
        $this->getJson('/api/gorukle/now-playing')->assertJson(['track_key' => self::KEY, 'likes' => 1]);
    }

    public function test_track_without_isrc_falls_back_to_the_spotify_id(): void
    {
        $this->playing($this->item('sp9', 'Yerel', 'Biri', null));

        $this->getJson('/api/gorukle/now-playing')->assertJson(['track_key' => 'spotify:sp9']);
    }

    public function test_votes_are_scoped_to_the_store(): void
    {
        $other = Store::create(['name' => 'Kadıköy', 'slug' => 'kadikoy', 'theme_color' => '#fff']);
        $v = $this->visitor();
        SongVote::create(['store_id' => $other->id, 'visitor_id' => $v->id, 'track_key' => self::KEY, 'track_name' => 'x', 'artist' => 'y', 'vote' => 1]);

        $this->getJson('/api/gorukle/now-playing')->assertJson(['likes' => 0]);
    }

    public function test_alert_is_queued_once_when_dislikes_reach_the_threshold(): void
    {
        Queue::fake();
        config(['songs.dislike_alert_threshold' => 3]);

        $this->vote($this->visitor(), -1);
        $this->vote($this->visitor(), -1);
        Queue::assertNothingPushed();

        $this->vote($this->visitor(), -1);
        Queue::assertPushed(SendSongDislikeAlert::class, 1);

        $this->vote($this->visitor(), -1);
        Queue::assertPushed(SendSongDislikeAlert::class, 1);
    }

    public function test_no_alert_when_likes_outnumber_dislikes_or_alert_is_disabled(): void
    {
        Queue::fake();
        config(['songs.dislike_alert_threshold' => 2]);

        $this->vote($this->visitor(), 1);
        $this->vote($this->visitor(), 1);
        $this->vote($this->visitor(), 1);
        $this->vote($this->visitor(), -1);
        $this->vote($this->visitor(), -1);
        Queue::assertNothingPushed();

        Cache::flush();
        $this->playing($this->item('sp3', 'Yeni', 'Biri', 'TRNEW0000001'));
        config(['songs.dislike_alert_threshold' => 0]);
        $this->vote($this->visitor(), -1, 'isrc:TRNEW0000001');
        $this->vote($this->visitor(), -1, 'isrc:TRNEW0000001');
        Queue::assertNothingPushed();
    }

    public function test_alert_job_sends_a_telegram_message_and_survives_telegram_failing(): void
    {
        $this->vote($this->visitor(), -1);
        $this->vote($this->visitor(), 1);

        (new SendSongDislikeAlert($this->store->id, self::KEY, 'Sarı Gelin', 'Ahmet <Kaya>'))
            ->handle(app(SongVoteService::class), app(TelegramService::class));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains($request['text'], 'Görükle')
            && str_contains($request['text'], 'Ahmet &lt;Kaya&gt; – Sarı Gelin')
            && str_contains($request['text'], '1 kişi beğenmedi, 1 kişi beğendi'));

        Http::fake(['api.telegram.org/*' => Http::response('boom', 500)]);
        (new SendSongDislikeAlert($this->store->id, self::KEY, 'Sarı Gelin', 'Ahmet Kaya'))
            ->handle(app(SongVoteService::class), app(TelegramService::class));
        $this->addToAssertionCount(1); // no exception escaped
    }

    public function test_admin_widget_lists_voted_songs_with_net_score(): void
    {
        $this->actingAs(User::factory()->create());

        $this->vote($this->visitor(), 1);
        $this->vote($this->visitor(), 1);
        $this->vote($this->visitor(), -1);

        Livewire::test(SongVoteTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertSeeText('Sarı Gelin')
            ->assertSeeText('Ahmet Kaya')
            ->assertSeeText('+1')
            ->assertSeeText('3 oy · 3 ziyaretçi');
    }
}
