<?php

namespace Tests\Feature;

use App\Models\Poster;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosterStoreScopeTest extends TestCase
{
    use RefreshDatabase;

    private function store(string $slug): Store
    {
        return Store::create(['name' => ucfirst($slug), 'slug' => $slug, 'theme_color' => '#ffb000']);
    }

    private function poster(string $title, int $priority = 0, array $stores = []): Poster
    {
        $poster = Poster::create(['title' => $title, 'priority' => $priority]);
        $poster->slides()->create(['title' => $title]);
        $poster->stores()->sync(array_map(fn (Store $s) => $s->id, $stores));

        return $poster;
    }

    public function test_poster_without_stores_shows_everywhere(): void
    {
        $poster = $this->poster('Herkes');

        $this->assertSame($poster->id, Poster::getActive($this->store('floyd'))->id);
        $this->assertSame($poster->id, Poster::getActive($this->store('crash'))->id);
        $this->assertSame($poster->id, Poster::getActive()->id);
    }

    public function test_store_poster_only_shows_in_its_store(): void
    {
        $floyd = $this->store('floyd');
        $crash = $this->store('crash');
        $poster = $this->poster('Floyd özel', stores: [$floyd]);

        $this->assertSame($poster->id, Poster::getActive($floyd)->id);
        $this->assertNull(Poster::getActive($crash));
    }

    public function test_higher_priority_poster_of_another_store_is_skipped(): void
    {
        $floyd = $this->store('floyd');
        $crash = $this->store('crash');
        $this->poster('Crash özel', priority: 9, stores: [$crash]);
        $general = $this->poster('Genel', priority: 1);

        $this->assertSame($general->id, Poster::getActive($floyd)->id);
    }

    public function test_menu_page_only_gets_the_poster_of_that_store(): void
    {
        $floyd = $this->store('floyd');
        $crash = $this->store('crash');
        $this->poster('Floyd özel', stores: [$floyd]);

        $this->get('/floyd')->assertInertia(fn ($page) => $page->where('activePoster.title', 'Floyd özel'));
        $this->get('/crash')->assertInertia(fn ($page) => $page->where('activePoster', null));
    }
}
