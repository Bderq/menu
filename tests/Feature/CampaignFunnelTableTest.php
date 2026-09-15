<?php

namespace Tests\Feature;

use App\Filament\Widgets\CampaignFunnelTable;
use App\Models\Campaign;
use App\Models\Interaction;
use App\Models\Store;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CampaignFunnelTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_impressions_clicks_and_ctr_are_computed_per_campaign(): void
    {
        $this->actingAs(User::factory()->create());

        $store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $visitor = Visitor::create(['uuid' => (string) Str::uuid(), 'last_seen_at' => now()]);
        $visit = Visit::create(['visitor_id' => $visitor->id, 'store_id' => $store->id, 'started_at' => now()]);

        $campaign = Campaign::create([
            'name' => 'Happy Hour',
            'display_title' => 'HAPPY HOUR',
            'type' => 'percentage',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
        ]);

        // 4 impressions, 1 click => 25% CTR
        for ($i = 0; $i < 4; $i++) {
            Interaction::create([
                'visit_id' => $visit->id,
                'interactable_type' => Campaign::class,
                'interactable_id' => $campaign->id,
                'type' => 'campaign_impression',
            ]);
        }
        Interaction::create([
            'visit_id' => $visit->id,
            'interactable_type' => Campaign::class,
            'interactable_id' => $campaign->id,
            'type' => 'click',
        ]);

        // A campaign with no funnel events at all must not appear.
        Campaign::create(['name' => 'Unseen', 'display_title' => 'UNSEEN', 'type' => 'percentage']);

        Livewire::test(CampaignFunnelTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertSeeText('Happy Hour')
            ->assertSeeText('25%')
            ->assertDontSeeText('Unseen');
    }
}
