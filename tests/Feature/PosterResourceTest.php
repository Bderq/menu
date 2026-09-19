<?php

namespace Tests\Feature;

use App\Filament\Resources\PosterResource\Pages\CreatePoster;
use App\Filament\Resources\PosterResource\Pages\ListPosters;
use App\Models\Poster;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PosterResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function slides(array $slides): array
    {
        $keyed = [];
        foreach ($slides as $i => $slide) {
            $keyed["item-$i"] = $slide;
        }

        return $keyed;
    }

    private function slide(string $title, array $extra = []): array
    {
        return array_merge(['title' => $title], $extra);
    }

    public function test_welcome_poster_requires_exactly_one_slide_and_no_image(): void
    {
        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides([$this->slide('Merhaba')]))
            ->fillForm([
                'title' => 'Karşılama',
                'type' => Poster::TYPE_WELCOME,
                'color_scheme' => 'dark',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $poster = Poster::sole();
        $this->assertSame(Poster::TYPE_WELCOME, $poster->type);
        $this->assertCount(1, $poster->slides);
        $this->assertNull($poster->slides->first()->image_path);
    }

    public function test_welcome_poster_rejects_two_slides(): void
    {
        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides([$this->slide('A'), $this->slide('B')]))
            ->fillForm([
                'title' => 'Karşılama',
                'type' => Poster::TYPE_WELCOME,
            ])
            ->call('create')
            ->assertHasFormErrors(['slides']);

        $this->assertSame(0, Poster::count());
    }

    public function test_story_and_snapshot_accept_one_to_six_slides_without_images(): void
    {
        Livewire::test(CreatePoster::class)
            ->set('data.slides', [])
            ->fillForm([
                'title' => 'Slaytsız',
                'type' => Poster::TYPE_STORY,
            ])
            ->call('create')
            ->assertHasFormErrors(['slides']);

        $this->assertSame(0, Poster::count());

        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides([$this->slide('A')]))
            ->fillForm([
                'title' => 'Tek slayt',
                'type' => Poster::TYPE_STORY,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['A'], Poster::sole()->slides->pluck('title')->all());
        Poster::query()->delete();

        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides(array_map(fn ($i) => $this->slide("S$i"), range(1, 7))))
            ->fillForm([
                'title' => 'Yedi slayt',
                'type' => Poster::TYPE_STORY,
            ])
            ->call('create')
            ->assertHasFormErrors(['slides']);

        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides([$this->slide('A'), $this->slide('B'), $this->slide('C')]))
            ->fillForm([
                'title' => 'Üç slayt',
                'type' => Poster::TYPE_STORY,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['A', 'B', 'C'], Poster::sole()->slides->pluck('title')->all());
    }

    public function test_snapshot_saves_captions_and_keeps_slide_order(): void
    {
        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides([
                $this->slide('İlk', ['caption' => 'cuma gecesi ~']),
                $this->slide('İkinci', ['caption' => 'bizim köşe']),
            ]))
            ->fillForm([
                'title' => 'Şipşak',
                'type' => Poster::TYPE_SNAPSHOT,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $slides = Poster::sole()->slides;
        $this->assertSame(['İlk', 'İkinci'], $slides->pluck('title')->all());
        $this->assertSame(['cuma gecesi ~', 'bizim köşe'], $slides->pluck('caption')->all());
        $this->assertSame($slides->pluck('sort')->sort()->values()->all(), $slides->pluck('sort')->all());
        $this->assertCount(2, array_unique($slides->pluck('sort')->all()));
    }

    public function test_list_page_shows_type_and_slide_count(): void
    {
        $poster = Poster::create(['title' => 'Liste', 'type' => Poster::TYPE_STORY]);
        $poster->slides()->createMany([['title' => 'A'], ['title' => 'B']]);

        $component = Livewire::test(ListPosters::class)
            ->assertCanSeeTableRecords([$poster])
            ->assertTableColumnExists('type')
            ->assertTableColumnExists('slides_count');

        $this->assertSame(2, (int) $component->instance()->getTableRecords()->first()->slides_count);
    }

    public function test_frequency_is_selectable_and_defaults_to_always(): void
    {
        Livewire::test(CreatePoster::class)
            ->assertFormSet(['frequency' => Poster::FREQUENCY_ALWAYS])
            ->set('data.slides', $this->slides([$this->slide('A')]))
            ->fillForm(['title' => 'Haftalık', 'type' => Poster::TYPE_WELCOME, 'frequency' => Poster::FREQUENCY_WEEKLY])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(Poster::FREQUENCY_WEEKLY, Poster::sole()->frequency);
    }

    public function test_unknown_frequency_is_rejected(): void
    {
        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides([$this->slide('A')]))
            ->fillForm(['title' => 'Bozuk', 'type' => Poster::TYPE_WELCOME, 'frequency' => 'yearly'])
            ->call('create')
            ->assertHasFormErrors(['frequency']);

        $this->assertSame(0, Poster::count());
    }

    public function test_photo_poster_requires_an_image_and_needs_no_text(): void
    {
        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides([[]]))
            ->fillForm(['title' => 'Sadece foto', 'type' => Poster::TYPE_PHOTO])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, Poster::count());

        Storage::fake('public');
        Storage::disk('public')->put('posters/a.webp', 'x');
        Storage::disk('public')->put('posters/b.webp', 'x');

        Livewire::test(CreatePoster::class)
            ->set('data.slides', $this->slides([
                ['image_path' => ['f-a' => 'posters/a.webp']],
                ['image_path' => ['f-b' => 'posters/b.webp']],
            ]))
            ->fillForm(['title' => 'Sadece foto', 'type' => Poster::TYPE_PHOTO])
            ->call('create')
            ->assertHasNoFormErrors();

        $slides = Poster::sole()->slides;
        $this->assertSame(Poster::TYPE_PHOTO, Poster::sole()->type);
        $this->assertCount(2, $slides);
        $this->assertSame(['Sadece foto', 'Sadece foto'], $slides->pluck('title')->all());
        $this->assertNull($slides->first()->body);
        $this->assertNull($slides->first()->cta_text);
    }
}
