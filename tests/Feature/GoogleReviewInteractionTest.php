<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackVisitor;
use App\Models\GoogleReviewInteraction;
use App\Models\Store;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleReviewInteractionTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        Visitor::create(['uuid' => '7f1c2d3e-4a5b-4c6d-8e9f-0a1b2c3d4e5f', 'last_seen_at' => now()]);
    }

    private function asVisitor()
    {
        return $this->withUnencryptedCookie(TrackVisitor::CONSENT_COOKIE, '1')->withCookie(TrackVisitor::COOKIE, '7f1c2d3e-4a5b-4c6d-8e9f-0a1b2c3d4e5f')
            ->withHeader('User-Agent', self::UA)
            ->withCredentials();
    }

    public function test_showed_within_30_days_returns_existing_interaction_instead_of_a_new_one(): void
    {
        $first = $this->asVisitor()->postJson("/api/{$this->store->slug}/review-interaction")->assertOk()->json();

        $second = $this->asVisitor()->postJson("/api/{$this->store->slug}/review-interaction")->assertOk()->json();

        $this->assertSame($first['id'], $second['id']);
        $this->assertDatabaseCount('google_review_interactions', 1);
    }

    public function test_showed_after_30_days_opens_a_new_interaction(): void
    {
        $first = $this->asVisitor()->postJson("/api/{$this->store->slug}/review-interaction")->assertOk()->json();
        GoogleReviewInteraction::where('id', $first['id'])->update(['showed_at' => now()->subDays(31)]);

        $second = $this->asVisitor()->postJson("/api/{$this->store->slug}/review-interaction")->assertOk()->json();

        $this->assertNotSame($first['id'], $second['id']);
        $this->assertDatabaseCount('google_review_interactions', 2);
    }

    public function test_google_clicked_always_sets_status_accepted(): void
    {
        // Simulates the old buggy flow's worst case: something already marked
        // this row 'dismissed' before the click landed. google-clicked must
        // still win — a real conversion is never allowed to end up dismissed.
        $interaction = GoogleReviewInteraction::create([
            'visitor_id' => Visitor::first()->id,
            'store_id' => $this->store->id,
            'status' => 'dismissed',
            'showed_at' => now(),
            'responded_at' => now(),
        ]);

        $this->asVisitor()
            ->postJson("/api/{$this->store->slug}/review-interaction/{$interaction->id}/google-clicked")
            ->assertOk()
            ->assertJson(['status' => 'accepted', 'google_redirected' => true]);

        $this->assertDatabaseHas('google_review_interactions', [
            'id' => $interaction->id,
            'status' => 'accepted',
            'google_redirected' => true,
        ]);
    }
}
