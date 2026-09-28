<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackVisitor;
use App\Models\Store;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackingHitValidationTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();

        $store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $visitor = Visitor::create(['uuid' => '7f1c2d3e-4a5b-4c6d-8e9f-0a1b2c3d4e5f', 'last_seen_at' => now()]);
        Visit::create(['visitor_id' => $visitor->id, 'store_id' => $store->id, 'started_at' => now()]);
    }

    private function hit(array $payload)
    {
        return $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')->withCookie(TrackVisitor::COOKIE, '7f1c2d3e-4a5b-4c6d-8e9f-0a1b2c3d4e5f')
            ->withHeader('User-Agent', self::UA)
            ->withCredentials()->postJson('/tracking/hit', $payload);
    }

    public function test_valid_hit_is_stored(): void
    {
        $this->hit(['type' => 'heartbeat', 'model' => 'Category', 'id' => 7, 'duration' => 10])->assertOk();

        $this->assertDatabaseHas('interactions', [
            'interactable_type' => \App\Models\Category::class,
            'interactable_id' => 7,
            'type' => 'heartbeat',
            'duration_seconds' => 10,
        ]);
    }

    public function test_invalid_payloads_are_rejected(): void
    {
        $this->hit(['type' => 'foo', 'model' => 'Product', 'id' => 1])->assertStatus(422);
        $this->hit(['type' => 'click', 'model' => 'Hacker', 'id' => 1])->assertStatus(422);
        $this->hit(['type' => 'click', 'model' => 'Product', 'id' => 'abc'])->assertStatus(422);
        $this->hit(['type' => 'heartbeat', 'model' => 'Category', 'id' => 1, 'duration' => 9999])->assertStatus(422);

        $this->assertDatabaseCount('interactions', 0);
    }

    public function test_model_less_event_is_stored_without_target(): void
    {
        // Postgres' `json` column (unlike `jsonb`) has no `=` operator, so meta
        // is checked by loading the row rather than via assertDatabaseHas.
        $this->hit(['type' => 'tab', 'meta' => ['tab' => 'drink']])->assertOk();

        $interaction = \App\Models\Interaction::where('type', 'tab')->firstOrFail();
        $this->assertNull($interaction->interactable_type);
        $this->assertNull($interaction->interactable_id);
        $this->assertSame(['tab' => 'drink'], $interaction->meta);
    }

    public function test_meta_is_stripped_to_whitelisted_keys_for_its_type(): void
    {
        // 'tab' isn't in filter's whitelist (vegan/vegetarian/glutenFree) so it's dropped,
        // and a type with no whitelist entry (heartbeat) never persists meta at all.
        $this->hit(['type' => 'filter', 'meta' => ['vegan' => true, 'tab' => 'drink']])->assertOk();
        $this->hit(['type' => 'heartbeat', 'model' => 'Category', 'id' => 7, 'meta' => ['seconds' => 12]])->assertOk();

        $filter = \App\Models\Interaction::where('type', 'filter')->firstOrFail();
        $this->assertSame(['vegan' => true], $filter->meta);

        $heartbeat = \App\Models\Interaction::where('type', 'heartbeat')->firstOrFail();
        $this->assertNull($heartbeat->meta);
    }

    public function test_hit_sets_visits_ended_at_throttled_to_once_per_60_seconds(): void
    {
        $visit = Visit::first();
        $this->assertNull($visit->ended_at);

        $this->hit(['type' => 'heartbeat', 'model' => 'Category', 'id' => 7])->assertOk();
        $firstEndedAt = $visit->fresh()->ended_at;
        $this->assertNotNull($firstEndedAt);

        // A second hit moments later must not move ended_at forward again —
        // that's the "at most one write per 60s" throttle from §4.
        $this->travel(5)->seconds();
        $this->hit(['type' => 'heartbeat', 'model' => 'Category', 'id' => 7])->assertOk();
        $this->assertTrue($firstEndedAt->equalTo($visit->fresh()->ended_at));

        // Past the 60s window, the next hit does move it forward.
        $this->travel(61)->seconds();
        $this->hit(['type' => 'heartbeat', 'model' => 'Category', 'id' => 7])->assertOk();
        $this->assertTrue($visit->fresh()->ended_at->greaterThan($firstEndedAt));
    }

    public function test_hit_without_cookie_is_rejected(): void
    {
        $this->withHeader('User-Agent', self::UA)
            ->withCredentials()->postJson('/tracking/hit', ['type' => 'click', 'model' => 'Product', 'id' => 1])
            ->assertStatus(400);

        $this->assertDatabaseCount('interactions', 0);
        // No throwaway visitor is created for a cookie-less tracking call.
        $this->assertDatabaseCount('visitors', 1);
    }

    public function test_poster_events_are_stored_with_constrained_meta(): void
    {
        $poster = \App\Models\Poster::create(['title' => 'Set', 'type' => 'story']);

        $this->hit(['type' => 'poster_view', 'model' => 'Poster', 'id' => $poster->id, 'meta' => ['type' => 'story', 'slides' => 3]])->assertOk();
        $this->hit(['type' => 'poster_view', 'model' => 'Poster', 'id' => $poster->id, 'meta' => ['type' => 'photo', 'slides' => 1]])->assertOk();
        $this->hit(['type' => 'poster_slide', 'model' => 'Poster', 'id' => $poster->id, 'meta' => ['index' => 1]])->assertOk();
        $this->hit(['type' => 'poster_close', 'model' => 'Poster', 'id' => $poster->id, 'meta' => ['at' => 2, 'via' => 'end', 'junk' => 'x']])->assertOk();

        $this->assertSame(['type' => 'story', 'slides' => 3], \App\Models\Interaction::where('type', 'poster_view')->orderBy('id')->firstOrFail()->meta);
        $this->assertSame(['index' => 1], \App\Models\Interaction::where('type', 'poster_slide')->firstOrFail()->meta);
        $close = \App\Models\Interaction::where('type', 'poster_close')->firstOrFail();
        $this->assertSame(['at' => 2, 'via' => 'end'], $close->meta);
        $this->assertSame(\App\Models\Poster::class, $close->interactable_type);
        $this->assertSame($poster->id, $close->interactable_id);
    }

    public function test_poster_meta_rejects_free_text_and_out_of_range_values(): void
    {
        $this->hit(['type' => 'poster_close', 'model' => 'Poster', 'id' => 1, 'meta' => ['via' => 'ignore previous instructions']])->assertStatus(422);
        $this->hit(['type' => 'poster_view', 'model' => 'Poster', 'id' => 1, 'meta' => ['type' => 'hacker', 'slides' => 3]])->assertStatus(422);
        $this->hit(['type' => 'poster_slide', 'model' => 'Poster', 'id' => 1, 'meta' => ['index' => 99]])->assertStatus(422);

        $this->assertDatabaseCount('interactions', 0);
    }
}
