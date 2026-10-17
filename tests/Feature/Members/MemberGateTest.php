<?php

namespace Tests\Feature\Members;

use App\Jobs\ProcessGuestMessage;
use App\Models\Category;
use App\Models\GuestMessage;
use App\Models\Member;
use App\Models\Poll;
use App\Models\PollVote;
use App\Models\Product;
use App\Models\Visitor;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Members\Concerns\FakesGoogle;
use Tests\TestCase;

class MemberGateTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    private const MESSAGE = 'Biraz Duman çalar mısınız lütfen';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->fakeGoogle();
        config(['members.enforce' => true]);
    }

    /** A logged-in device whose member already picked a nickname. */
    private function memberDevice(string $sub = '1100000000001', string $nickname = 'Kaptan'): Visitor
    {
        $visitor = $this->device();
        $this->login($visitor, ['sub' => $sub]);
        $visitor->refresh()->member->update(['nickname' => $nickname, 'nickname_key' => mb_strtolower($nickname)]);

        return $visitor;
    }

    private function product(): Product
    {
        $category = Category::create(['name' => 'Kokteyl', 'slug' => 'kokteyl', 'type' => 'drink']);

        return Product::create(['name' => 'Mojito', 'category_id' => $category->id]);
    }

    private function poll(): Poll
    {
        $poll = Poll::create(['title' => 'Müzik', 'question' => 'Nasıl?', 'status' => 'active', 'show_once' => false]);
        $poll->schedules()->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $poll->options()->create(['text' => 'İyi']);

        return $poll;
    }

    private function message(Visitor $visitor)
    {
        return $this->asDevice($visitor)->postJson('/api/gorukle/message', ['content' => self::MESSAGE]);
    }

    public function test_flag_off_keeps_the_old_behaviour(): void
    {
        config(['members.enforce' => false]);
        $visitor = $this->device();

        $this->message($visitor)->assertCreated();
        $this->asDevice($visitor)->postJson('/tracking/vote', ['product_id' => $this->product()->id])->assertOk();
    }

    public function test_guest_without_account_is_asked_to_log_in(): void
    {
        $visitor = $this->device();
        $poll = $this->poll();

        $this->message($visitor)->assertStatus(401)->assertJson(['requires_member' => true]);
        $this->asDevice($visitor)->postJson('/tracking/vote', ['product_id' => $this->product()->id])->assertStatus(401);
        $this->asDevice($visitor)->postJson("/api/gorukle/polls/{$poll->id}/vote", ['option_id' => $poll->options->first()->id])->assertStatus(401);

        $this->assertSame(0, GuestMessage::count() + Vote::count() + PollVote::count());
    }

    public function test_member_without_nickname_is_asked_for_one(): void
    {
        $visitor = $this->device();
        $this->login($visitor);

        $this->message($visitor)->assertStatus(403)->assertJson(['requires_nickname' => true]);
    }

    public function test_member_message_is_linked_and_forwarded(): void
    {
        $visitor = $this->memberDevice();

        $this->message($visitor)->assertCreated();

        $message = GuestMessage::sole();
        $this->assertSame($visitor->member_id, $message->member_id);
        $this->assertFalse($message->is_suppressed);
        Queue::assertPushed(ProcessGuestMessage::class);
    }

    public function test_daily_limit_follows_the_member_across_devices(): void
    {
        $phone = $this->memberDevice();
        $this->message($phone)->assertCreated();
        $this->message($phone)->assertCreated();

        $tablet = $this->device();
        $this->login($tablet);

        $this->message($tablet)->assertStatus(429);
        $this->assertSame(2, GuestMessage::count());
    }

    public function test_different_members_on_the_same_wifi_each_get_their_quota(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->message($this->memberDevice((string) $i, "Misafir {$i}"))->assertCreated();
        }

        $this->assertSame(12, GuestMessage::count());
    }

    public function test_banned_member_is_silently_ignored(): void
    {
        $visitor = $this->memberDevice();
        Member::sole()->update(['banned_at' => now()]);
        $product = $this->product();
        $poll = $this->poll();

        $this->message($visitor)->assertCreated();
        $this->assertTrue(GuestMessage::sole()->is_suppressed);
        Queue::assertNotPushed(ProcessGuestMessage::class);

        $this->asDevice($visitor)->postJson('/tracking/vote', ['product_id' => $product->id])->assertJson(['status' => 'added']);
        $this->assertSame(0, Vote::count());

        $this->asDevice($visitor)->postJson("/api/gorukle/polls/{$poll->id}/vote", ['option_id' => $poll->options->first()->id])->assertOk();
        $this->assertSame(0, PollVote::count());
    }

    public function test_suppressed_message_job_never_reaches_telegram(): void
    {
        $this->device();

        $message = GuestMessage::create([
            'store_id' => \App\Models\Store::sole()->id,
            'content' => self::MESSAGE,
            'ip_address' => '10.0.0.1',
            'is_suppressed' => true,
        ]);

        // Would throw on the unfaked Gemini/Telegram HTTP calls if it got past the guard.
        app()->call([new ProcessGuestMessage($message), 'handle']);
        $this->assertTrue(true);
    }

    public function test_one_like_per_member_across_devices(): void
    {
        $product = $this->product();
        $phone = $this->memberDevice();
        $this->asDevice($phone)->postJson('/tracking/vote', ['product_id' => $product->id])->assertJson(['status' => 'added']);

        $tablet = $this->device();
        $this->login($tablet);

        // Same person on another device: the heart is already on, tapping it removes the like.
        $this->asDevice($tablet)->get('/gorukle')->assertInertia(fn ($page) => $page->where('likedProductIds', [$product->id]));
        $this->asDevice($tablet)->postJson('/tracking/vote', ['product_id' => $product->id])->assertJson(['status' => 'removed']);
        $this->assertSame(0, Vote::count());
    }

    public function test_one_poll_vote_per_member_across_devices(): void
    {
        $poll = $this->poll();
        $option = $poll->options->first();

        $this->asDevice($this->memberDevice())->postJson("/api/gorukle/polls/{$poll->id}/vote", ['option_id' => $option->id])->assertOk();

        $tablet = $this->device();
        $this->login($tablet);
        $this->asDevice($tablet)->postJson("/api/gorukle/polls/{$poll->id}/vote", ['option_id' => $option->id])->assertStatus(409);

        $this->assertSame(1, PollVote::count());
        $this->asDevice($tablet)->getJson('/api/gorukle/polls')->assertJsonPath('0.voted_option_id', $option->id);
    }

    public function test_likes_and_votes_from_before_login_move_to_the_member(): void
    {
        config(['members.enforce' => false]); // they were made before membership was required
        $product = $this->product();
        $poll = $this->poll();
        $visitor = $this->device();
        $this->asDevice($visitor)->postJson('/tracking/vote', ['product_id' => $product->id]);
        $this->asDevice($visitor)->postJson("/api/gorukle/polls/{$poll->id}/vote", ['option_id' => $poll->options->first()->id]);

        $this->login($visitor);

        $member = Member::sole();
        $this->assertSame($member->id, Vote::sole()->member_id);
        $this->assertSame($member->id, PollVote::sole()->member_id);
    }

    public function test_adoption_skips_what_the_member_already_has(): void
    {
        $product = $this->product();
        $this->asDevice($this->memberDevice())->postJson('/tracking/vote', ['product_id' => $product->id]);

        config(['members.enforce' => false]);
        $other = $this->device();
        $this->asDevice($other)->postJson('/tracking/vote', ['product_id' => $product->id]);

        $this->login($other)->assertOk(); // must not hit unique(member_id, product_id)

        $this->assertSame(1, Vote::whereNotNull('member_id')->count());
        $this->assertSame(2, Vote::count());
    }
}
