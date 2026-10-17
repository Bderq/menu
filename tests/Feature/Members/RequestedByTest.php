<?php

namespace Tests\Feature\Members;

use App\Models\GuestMessage;
use App\Models\Member;
use App\Models\SongRequest;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Members\Concerns\FakesGoogle;
use Tests\TestCase;

class RequestedByTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    private const URI = 'spotify:track:bu-aksam';

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeGoogle();

        $this->store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $this->store->forceFill([
            'spotify_client_id' => 'id',
            'spotify_client_secret' => 'secret',
            'spotify_refresh_token' => 'refresh',
        ])->save();

        Http::fake([
            'accounts.spotify.com/*' => Http::response(['access_token' => 'tok']),
            'api.spotify.com/v1/me/player/currently-playing' => Http::response([
                'progress_ms' => 1000,
                'item' => [
                    'id' => 'bu-aksam', 'uri' => self::URI, 'name' => 'Bu Akşam', 'duration_ms' => 200000,
                    'artists' => [['name' => 'Duman']], 'album' => ['name' => 'X', 'images' => []],
                    'external_urls' => ['spotify' => 'https://open.spotify.com/track/bu-aksam'],
                ],
            ]),
        ]);
    }

    private function queuedBy(?Member $member, string $uri = self::URI, $queuedAt = null): void
    {
        $message = GuestMessage::create([
            'store_id' => $this->store->id, 'ip_address' => '10.0.0.1',
            'content' => 'Duman Bu Akşam lütfen', 'member_id' => $member?->id,
        ]);

        SongRequest::create([
            'guest_message_id' => $message->id, 'store_id' => $this->store->id,
            'candidates' => [], 'status' => SongRequest::STATUS_QUEUED,
            'chosen_track_uri' => $uri, 'queued_at' => $queuedAt ?? now()->subMinutes(5),
        ]);
    }

    private function kaptan(): Member
    {
        return Member::create(['google_sub' => '1100000000001', 'nickname' => 'Kaptan', 'nickname_key' => 'kaptan']);
    }

    private function nowPlaying(?\App\Models\Visitor $as = null)
    {
        $request = $as ? $this->asDevice($as) : $this->withHeader('User-Agent', self::UA);

        return $request->getJson('/api/gorukle/now-playing')->assertOk();
    }

    public function test_shows_who_requested_the_playing_song(): void
    {
        $this->queuedBy($this->kaptan());

        $this->nowPlaying()->assertJson(['requested_by' => 'Kaptan', 'requested_by_me' => false]);
    }

    public function test_the_requester_sees_it_as_their_own(): void
    {
        $this->kaptan();
        $visitor = $this->device();
        $this->login($visitor);
        $this->queuedBy(Member::sole());

        $this->nowPlaying($visitor)->assertJson(['requested_by' => 'Kaptan', 'requested_by_me' => true]);
    }

    public function test_nothing_when_no_matching_recent_request(): void
    {
        $this->queuedBy($this->kaptan(), 'spotify:track:other');
        $this->queuedBy(Member::sole(), self::URI, now()->subHours(7));
        $this->queuedBy(null); // pre-membership request

        $this->nowPlaying()->assertJson(['requested_by' => null, 'requested_by_me' => false]);
    }

    public function test_banned_member_stays_anonymous(): void
    {
        $member = $this->kaptan();
        $member->update(['banned_at' => now()]);
        $this->queuedBy($member);

        $this->nowPlaying()->assertJson(['requested_by' => null]);
    }
}
