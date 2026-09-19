<?php

namespace Tests\Feature;

use App\Filament\Resources\PosterResource\Pages\CreatePoster;
use App\Filament\Resources\PosterResource\Pages\ListPosters;
use App\Models\Poster;
use App\Models\User;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PosterScheduleTest extends TestCase
{
    use RefreshDatabase;

    // 2026-09-18 is a Friday, 2026-09-19 a Saturday (Europe/Istanbul).
    private function at(string $dayTime): Carbon
    {
        return Carbon::parse($dayTime, 'Europe/Istanbul');
    }

    private function poster(array $schedule): Poster
    {
        return new Poster($schedule);
    }

    public function test_no_schedule_means_always(): void
    {
        $poster = $this->poster([]);

        $this->assertTrue($poster->isScheduledAt($this->at('2026-09-18 03:00')));
        $this->assertTrue($poster->isScheduledAt($this->at('2026-09-19 23:59')));
        $this->assertSame('Her gün', $poster->scheduleSummary());
    }

    public function test_empty_days_array_means_every_day(): void
    {
        $this->assertTrue($this->poster(['schedule_days' => []])->isScheduledAt($this->at('2026-09-19 12:00')));
    }

    public function test_selected_weekdays_only(): void
    {
        $friday = $this->poster(['schedule_days' => [5]]);

        $this->assertTrue($friday->isScheduledAt($this->at('2026-09-18 12:00')));
        $this->assertFalse($friday->isScheduledAt($this->at('2026-09-19 12:00')));
        $this->assertSame('Cum', $friday->scheduleSummary());
    }

    public function test_string_day_values_from_the_form_work(): void
    {
        $this->assertTrue($this->poster(['schedule_days' => ['5', '6']])->isScheduledAt($this->at('2026-09-19 12:00')));
    }

    public function test_daily_time_window_is_start_inclusive_end_exclusive(): void
    {
        $poster = $this->poster(['schedule_from' => '18:00:00', 'schedule_to' => '21:00:00']);

        $this->assertFalse($poster->isScheduledAt($this->at('2026-09-18 17:59')));
        $this->assertTrue($poster->isScheduledAt($this->at('2026-09-18 18:00')));
        $this->assertTrue($poster->isScheduledAt($this->at('2026-09-18 20:59')));
        $this->assertFalse($poster->isScheduledAt($this->at('2026-09-18 21:00')));
        $this->assertSame('Her gün · 18:00–21:00', $poster->scheduleSummary());
    }

    public function test_overnight_window_belongs_to_the_day_it_starts_on(): void
    {
        $poster = $this->poster(['schedule_days' => [5], 'schedule_from' => '22:00', 'schedule_to' => '02:00']);

        $this->assertTrue($poster->isScheduledAt($this->at('2026-09-18 23:00')), 'Friday 23:00');
        $this->assertTrue($poster->isScheduledAt($this->at('2026-09-19 01:59')), 'Saturday 01:59 is still Friday night');
        $this->assertFalse($poster->isScheduledAt($this->at('2026-09-19 02:00')), 'window ended');
        $this->assertFalse($poster->isScheduledAt($this->at('2026-09-19 23:00')), 'Saturday night was not selected');
        $this->assertFalse($poster->isScheduledAt($this->at('2026-09-18 01:00')), 'Friday 01:00 belongs to Thursday night');
        $this->assertFalse($poster->isScheduledAt($this->at('2026-09-18 12:00')), 'Friday midday');
    }

    public function test_half_set_or_equal_times_are_not_a_window(): void
    {
        $this->assertTrue($this->poster(['schedule_from' => '18:00'])->isScheduledAt($this->at('2026-09-18 03:00')));
        $this->assertTrue($this->poster(['schedule_from' => '10:00', 'schedule_to' => '10:00'])->isScheduledAt($this->at('2026-09-18 03:00')));
    }

    public function test_get_active_skips_a_higher_priority_poster_outside_its_schedule(): void
    {
        $this->travelTo($this->at('2026-09-19 12:00')); // Saturday noon

        $fridayOnly = Poster::create(['title' => 'Cuma', 'priority' => 9, 'schedule_days' => [5]]);
        $always = Poster::create(['title' => 'Her gün', 'priority' => 1]);
        foreach ([$fridayOnly, $always] as $p) {
            $p->slides()->create(['title' => $p->title]);
        }

        $this->assertSame($always->id, Poster::getActive()->id);

        $this->travelTo($this->at('2026-09-18 12:00')); // Friday noon

        $this->assertSame($fridayOnly->id, Poster::getActive()->id);
    }

    public function test_get_active_is_null_when_nothing_is_scheduled_now(): void
    {
        $this->travelTo($this->at('2026-09-19 12:00'));
        $poster = Poster::create(['title' => 'Cuma', 'schedule_days' => [5]]);
        $poster->slides()->create(['title' => 'A']);

        $this->assertNull(Poster::getActive());
    }

    public function test_admin_saves_schedule_and_lists_summary_and_status(): void
    {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->travelTo($this->at('2026-09-19 12:00')); // Saturday

        Livewire::test(CreatePoster::class)
            ->set('data.slides', ['a' => ['title' => 'A']])
            ->fillForm([
                'title' => 'Cuma Gecesi',
                'type' => Poster::TYPE_WELCOME,
                'schedule_days' => [5],
                'schedule_from' => '22:00',
                'schedule_to' => '02:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $poster = Poster::sole();
        $this->assertSame([5], array_map('intval', $poster->schedule_days));
        $this->assertSame('22:00', substr($poster->schedule_from, 0, 5));
        $this->assertSame('Cum · 22:00–02:00', $poster->scheduleSummary());

        Livewire::test(ListPosters::class)
            ->assertSeeText('Cum · 22:00–02:00')
            ->assertSeeText('Takvim dışı');
    }

    public function test_admin_requires_both_times_and_rejects_identical_ones(): void
    {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreatePoster::class)
            ->set('data.slides', ['a' => ['title' => 'A']])
            ->fillForm(['title' => 'Yarım', 'type' => Poster::TYPE_WELCOME, 'schedule_from' => '18:00'])
            ->call('create')
            ->assertHasFormErrors(['schedule_to']);

        Livewire::test(CreatePoster::class)
            ->set('data.slides', ['a' => ['title' => 'A']])
            ->fillForm(['title' => 'Aynı', 'type' => Poster::TYPE_WELCOME, 'schedule_from' => '18:00', 'schedule_to' => '18:00'])
            ->call('create')
            ->assertHasFormErrors(['schedule_to']);

        $this->assertSame(0, Poster::count());
    }
}
