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

    public function test_slide_image_is_optional(): void
    {
        $poster = Poster::create(['title' => 'Set', 'type' => Poster::TYPE_SNAPSHOT]);
        $slide = PosterSlide::create(['poster_id' => $poster->id, 'title' => 'Fotoğrafsız']);

        $this->assertNull($slide->fresh()->image_path);
    }

    public function test_copy_migration_turns_legacy_poster_into_one_slide_and_is_idempotent(): void
    {
        $poster = Poster::create([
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
        $poster = Poster::create(['title' => 'Sade']);

        $this->copyMigration();

        $slide = PosterSlide::where('poster_id', $poster->id)->sole();
        $this->assertNull($slide->image_path);
        $this->assertNull($slide->body);
    }

    public function test_copy_migration_skips_posters_that_already_have_slides(): void
    {
        $poster = Poster::create(['title' => 'Var']);
        PosterSlide::create(['poster_id' => $poster->id, 'title' => 'Elle eklendi']);

        $this->copyMigration();

        $this->assertSame(1, DB::table('poster_slides')->where('poster_id', $poster->id)->count());
    }
}
