<?php

namespace Tests\Feature;

use App\Models\Poster;
use App\Models\PosterSlide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosterSlidesTest extends TestCase
{
    use RefreshDatabase;

    /** The legacy columns are gone after the drop migration; recreate them for the copy-migration tests. */
    private function withLegacyColumns(): void
    {
        (require database_path('migrations/2026_09_19_070000_drop_legacy_content_columns_from_posters_table.php'))->down();
    }

    private function legacyPoster(array $attributes): Poster
    {
        $this->withLegacyColumns();
        $id = DB::table('posters')->insertGetId(array_merge(['type' => 'welcome', 'created_at' => now(), 'updated_at' => now()], $attributes));

        return Poster::findOrFail($id);
    }

    private function copyMigration(): void
    {
        (require database_path('migrations/2026_09_19_060200_copy_posters_into_poster_slides.php'))->up();
    }

    public function test_new_poster_defaults_to_welcome_type(): void
    {
        $poster = Poster::create(['title' => 'Merhaba']);

        $this->assertSame(Poster::TYPE_WELCOME, $poster->fresh()->type);
    }

    public function test_slides_are_returned_in_sort_order_and_cascade_on_delete(): void
    {
        $poster = Poster::create(['title' => 'Set', 'type' => Poster::TYPE_STORY]);
        PosterSlide::create(['poster_id' => $poster->id, 'sort' => 2, 'title' => 'C']);
        PosterSlide::create(['poster_id' => $poster->id, 'sort' => 0, 'title' => 'A']);
        PosterSlide::create(['poster_id' => $poster->id, 'sort' => 1, 'title' => 'B']);

        $this->assertSame(['A', 'B', 'C'], $poster->slides->pluck('title')->all());

        $poster->delete();

        $this->assertSame(0, PosterSlide::count());
    }

    public function test_legacy_content_columns_are_gone_from_posters(): void
    {
        foreach (['subtitle', 'body', 'image_path', 'badge_text', 'cta_text', 'cta_url'] as $column) {
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('posters', $column), $column);
        }
    }

    public function test_slide_image_is_optional(): void
    {
        $poster = Poster::create(['title' => 'Set', 'type' => Poster::TYPE_SNAPSHOT]);
        $slide = PosterSlide::create(['poster_id' => $poster->id, 'title' => 'Fotoğrafsız']);

        $this->assertNull($slide->fresh()->image_path);
    }

    public function test_copy_migration_turns_legacy_poster_into_one_slide_and_is_idempotent(): void
    {
        $poster = $this->legacyPoster([
            'title' => 'Islak Burger',
            'subtitle' => 'Bu hafta sonu',
            'body' => 'Sınırlı sayıda.',
            'badge_text' => 'YENİ',
            'image_path' => 'posters/islak-burger.webp',
            'cta_text' => 'Menüye Git',
            'cta_url' => '#menu',
        ]);

        $this->copyMigration();
        $this->copyMigration();

        $slides = PosterSlide::where('poster_id', $poster->id)->get();
        $this->assertCount(1, $slides);
        $slide = $slides->first();
        $this->assertSame('Islak Burger', $slide->title);
        $this->assertSame("Bu hafta sonu\nSınırlı sayıda.", $slide->body);
        $this->assertSame('YENİ', $slide->badge_text);
        $this->assertSame('posters/islak-burger.webp', $slide->image_path);
        $this->assertSame('Menüye Git', $slide->cta_text);
        $this->assertSame('#menu', $slide->cta_url);
    }

    public function test_copy_migration_handles_poster_without_image_or_text(): void
    {
        $poster = $this->legacyPoster(['title' => 'Sade']);

        $this->copyMigration();

        $slide = PosterSlide::where('poster_id', $poster->id)->sole();
        $this->assertNull($slide->image_path);
        $this->assertNull($slide->body);
    }

    public function test_copy_migration_skips_posters_that_already_have_slides(): void
    {
        $poster = $this->legacyPoster(['title' => 'Var']);
        PosterSlide::create(['poster_id' => $poster->id, 'title' => 'Elle eklendi']);

        $this->copyMigration();

        $this->assertSame(1, DB::table('poster_slides')->where('poster_id', $poster->id)->count());
    }

    public function test_get_active_skips_posters_without_slides_and_eager_loads_slides(): void
    {
        $empty = Poster::create(['title' => 'Boş', 'priority' => 10]);
        $withSlides = Poster::create(['title' => 'Dolu', 'priority' => 1, 'type' => Poster::TYPE_STORY]);
        $withSlides->slides()->createMany([['title' => 'A', 'sort' => 1], ['title' => 'B', 'sort' => 0]]);

        $active = Poster::getActive();

        $this->assertSame($withSlides->id, $active->id);
        $this->assertTrue($active->relationLoaded('slides'));
        $this->assertSame(['B', 'A'], $active->slides->pluck('title')->all());
        $this->assertNotSame($empty->id, $active->id);
    }

    public function test_get_active_still_respects_priority_dates_and_flag(): void
    {
        $low = Poster::create(['title' => 'Düşük', 'priority' => 1]);
        $high = Poster::create(['title' => 'Yüksek', 'priority' => 5]);
        $future = Poster::create(['title' => 'Gelecek', 'priority' => 9, 'starts_at' => now()->addDay()]);
        $expired = Poster::create(['title' => 'Bitti', 'priority' => 9, 'ends_at' => now()->subDay()]);
        $inactive = Poster::create(['title' => 'Pasif', 'priority' => 9, 'is_active' => false]);
        foreach ([$low, $high, $future, $expired, $inactive] as $p) {
            $p->slides()->create(['title' => $p->title]);
        }

        $this->assertSame($high->id, Poster::getActive()->id);
    }

    public function test_menu_page_passes_active_poster_with_slides_to_inertia(): void
    {
        \App\Models\Store::create(['name' => 'G', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $poster = Poster::create(['title' => 'Set', 'type' => Poster::TYPE_SNAPSHOT]);
        $poster->slides()->createMany([
            ['title' => 'Bir', 'caption' => 'not', 'sort' => 0],
            ['title' => 'İki', 'sort' => 1],
        ]);

        $this->get('/gorukle')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Menu/Index')
                ->where('activePoster.type', 'snapshot')
                ->has('activePoster.slides', 2)
                ->where('activePoster.slides.0.title', 'Bir')
                ->where('activePoster.slides.0.image_path', null));
    }

    public function test_frequency_defaults_to_always_and_is_sent_to_the_menu_page(): void
    {
        \App\Models\Store::create(['name' => 'G', 'slug' => 'gorukle', 'theme_color' => '#ffb000']);
        $poster = Poster::create(['title' => 'Varsayılan']);
        $poster->slides()->create(['title' => 'A']);

        $this->assertSame(Poster::FREQUENCY_ALWAYS, $poster->fresh()->frequency);

        $this->get('/gorukle')
            ->assertInertia(fn ($page) => $page->where('activePoster.frequency', 'always'));
    }

    public function test_editing_only_a_slide_bumps_the_poster_updated_at(): void
    {
        $poster = Poster::create(['title' => 'Set']);
        $slide = $poster->slides()->create(['title' => 'A']);
        $before = $poster->fresh()->updated_at;

        $this->travel(5)->minutes();
        $slide->update(['title' => 'B']);

        $this->assertTrue($poster->fresh()->updated_at->greaterThan($before));
    }
}
