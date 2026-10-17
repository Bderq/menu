<?php

namespace Tests\Feature\Members;

use App\Models\Category;
use App\Models\GuestMessage;
use App\Models\Member;
use App\Models\Product;
use App\Models\SongRequest;
use App\Models\Store;
use App\Models\Visitor;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Members\Concerns\FakesGoogle;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeGoogle();
    }

    private function memberDevice(string $sub, string $nickname): Visitor
    {
        $visitor = $this->device();
        $this->login($visitor, ['sub' => $sub]);
        $visitor->refresh()->member->update(['nickname' => $nickname, 'nickname_key' => mb_strtolower($nickname)]);

        return $visitor;
    }

    private function request(Member $member, string $status, ?string $track = null, $at = null): void
    {
        $message = GuestMessage::create([
            'store_id' => Store::sole()->id, 'ip_address' => '10.0.0.1',
            'content' => 'Bir şarkı çalar mısınız', 'member_id' => $member->id,
        ]);

        SongRequest::create([
            'guest_message_id' => $message->id, 'store_id' => Store::sole()->id, 'candidates' => [],
            'status' => $status, 'chosen_track_name' => $track, 'queued_at' => $at,
        ]);
    }

    public function test_profile_needs_login(): void
    {
        $this->asDevice($this->device())->getJson('/api/member/profile')
            ->assertStatus(401)->assertJson(['requires_member' => true]);
    }

    public function test_profile_shows_own_stats_and_played_requests(): void
    {
        $visitor = $this->memberDevice('1', 'Kaptan');
        $member = $visitor->member;
        $this->request($member, SongRequest::STATUS_QUEUED, 'Duman – Bu Akşam', now()->subDay());
        $this->request($member, SongRequest::STATUS_QUEUED, 'Barış Manço – Dönence', now());
        $this->request($member, SongRequest::STATUS_DISMISSED);
        $category = Category::create(['name' => 'Kokteyl', 'slug' => 'kokteyl', 'type' => 'drink']);
        Vote::create(['visitor_id' => $visitor->id, 'member_id' => $member->id,
            'product_id' => Product::create(['name' => 'Mojito', 'category_id' => $category->id])->id]);

        $this->asDevice($visitor)->getJson('/api/member/profile')
            ->assertOk()
            ->assertJsonPath('nickname', 'Kaptan')
            ->assertJsonPath('stats', ['requests' => 3, 'played' => 2, 'likes' => 1])
            ->assertJsonPath('played.0.track', 'Barış Manço – Dönence')
            ->assertJsonPath('played.0.store', 'Gorukle')
            ->assertJsonPath('played.1.track', 'Duman – Bu Akşam')
            ->assertJsonMissingPath('email')
            ->assertJsonMissingPath('name');
    }

    public function test_profile_never_mixes_in_another_members_data(): void
    {
        $mine = $this->memberDevice('1', 'Kaptan');
        $theirs = $this->memberDevice('2', 'Reis');
        $this->request($theirs->member, SongRequest::STATUS_QUEUED, 'Başkasının şarkısı', now());

        // Query strings and ids can't point the endpoint at someone else.
        $this->asDevice($mine)->getJson('/api/member/profile?member_id='.$theirs->member_id)
            ->assertOk()
            ->assertJsonPath('nickname', 'Kaptan')
            ->assertJsonPath('stats.requests', 0)
            ->assertJsonPath('played', []);

        $this->asDevice($mine)->getJson('/api/member/profile/'.$theirs->member_id)->assertNotFound();
    }
}
