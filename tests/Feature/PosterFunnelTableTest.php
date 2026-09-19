<?php

namespace Tests\Feature;

use App\Filament\Widgets\PosterFunnelTable;
use App\Models\Interaction;
use App\Models\Poster;
use App\Models\Store;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PosterFunnelTableTest extends TestCase
{
    use RefreshDatabase;

    private function visit(Store $store): Visit
    {
        $visitor = Visitor::create(['uuid' => (string) Str::uuid(), 'last_seen_at' => now()]);

        return Visit::create(['visitor_id' => $visitor->id, 'store_id' => $store->id, 'started_at' => now()]);
    }

    private function event(Visit $visit, Poster $poster, string $type, ?array $meta = null): void
    {
        Interaction::create([
            'visit_id' => $visit->id,
            'interactable_type' => Poster::class,
            'interactable_id' => $poster->id,
            'type' => $type,
            'meta' => $meta,
        ]);
    }

    public function test_funnel_reach_and_close_rates_are_computed_per_poster(): void
    {
        $this->actingAs(User::factory()->create());
        $store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);

        $poster = Poster::create(['title' => 'Bahar Story', 'type' => Poster::TYPE_STORY]);
        $poster->slides()->createMany([['title' => 'A', 'sort' => 1], ['title' => 'B', 'sort' => 2], ['title' => 'C', 'sort' => 3]]);
        Poster::create(['title' => 'Hiç Görülmedi'])->slides()->create(['title' => 'X']);

        // 10 viewers: all see slide 0, 6 reach slide 1, 2 reach slide 2 (and finish);
        // 5 dismiss with the X, 2 finish, 1 taps the button, the rest leave silently.
        for ($i = 0; $i < 10; $i++) {
            $visit = $this->visit($store);
            $this->event($visit, $poster, 'poster_view', ['type' => 'story', 'slides' => 3]);
            $this->event($visit, $poster, 'poster_slide', ['index' => 0]);
            if ($i < 6) {
                $this->event($visit, $poster, 'poster_slide', ['index' => 1]);
            }
            if ($i < 2) {
                $this->event($visit, $poster, 'poster_slide', ['index' => 2]);
                $this->event($visit, $poster, 'poster_close', ['at' => 2, 'via' => 'end']);
            } elseif ($i < 7) {
                $this->event($visit, $poster, 'poster_close', ['at' => 1, 'via' => 'x']);
            } elseif ($i === 7) {
                $this->event($visit, $poster, 'poster_close', ['at' => 0, 'via' => 'cta']);
            }
        }

        Livewire::test(PosterFunnelTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertSeeText('Bahar Story')
            ->assertSeeText('1. 10 (100%) → 2. 6 (60%) → 3. 2 (20%)')
            ->assertSeeText('20%')   // ended: 2/10
            ->assertSeeText('50%')   // dismissed: 5/10
            ->assertSeeText('10%')   // clicked: 1/10
            ->assertDontSeeText('Hiç Görülmedi');
    }

    public function test_same_visit_replaying_a_slide_is_counted_once(): void
    {
        $this->actingAs(User::factory()->create());
        $store = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $poster = Poster::create(['title' => 'Tek', 'type' => Poster::TYPE_SNAPSHOT]);
        $poster->slides()->createMany([['title' => 'A'], ['title' => 'B']]);

        $visit = $this->visit($store);
        $this->event($visit, $poster, 'poster_view', ['type' => 'snapshot', 'slides' => 2]);
        $this->event($visit, $poster, 'poster_slide', ['index' => 0]);
        $this->event($visit, $poster, 'poster_slide', ['index' => 0]);

        Livewire::test(PosterFunnelTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertSeeText('1. 1 (100%) → 2. 0 (0%)');
    }

    public function test_store_filter_limits_the_funnel_to_that_store(): void
    {
        $this->actingAs(User::factory()->create());
        $gorukle = Store::create(['name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $floyd = Store::create(['name' => 'Floyd', 'slug' => 'floyd', 'theme_color' => '#00d1a0']);
        $poster = Poster::create(['title' => 'Ortak']);
        $poster->slides()->create(['title' => 'A']);

        foreach ([$gorukle, $gorukle, $floyd] as $store) {
            $visit = $this->visit($store);
            $this->event($visit, $poster, 'poster_view', ['type' => 'welcome', 'slides' => 1]);
            $this->event($visit, $poster, 'poster_slide', ['index' => 0]);
        }

        Livewire::test(PosterFunnelTable::class, ['pageFilters' => ['range' => '7d', 'store_id' => $floyd->id]])
            ->assertSeeText('1. 1 (100%)')
            ->assertDontSeeText('1. 3')
            ->assertDontSeeText('1. 2');

        Livewire::test(PosterFunnelTable::class, ['pageFilters' => ['range' => '7d', 'store_id' => $gorukle->id]])
            ->assertSeeText('1. 2 (100%)');
    }
}
