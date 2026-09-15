<?php

namespace Tests\Feature;

use App\Filament\Widgets\CategoryEngagementTable;
use App\Filament\Widgets\GoogleReviewFunnel;
use App\Filament\Widgets\HeatmapWeekHour;
use App\Filament\Widgets\MediaHubStats;
use App\Filament\Widgets\StatsOverview;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * §9 commit #8 — analytics widgets must not leak onto the main /admin
 * dashboard via Filament's panel-level auto-discovery; they belong only on
 * /admin/analytics and /admin/behavior, which explicitly list them.
 *
 * Checked against the panel's registered widget list rather than the
 * rendered HTML — Filament v5 widgets are lazy-loaded (fetched via a
 * follow-up Livewire request), so a raw GET's initial HTML never contains
 * any widget's content regardless of whether it's registered.
 */
class AdminMainDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_main_panel_only_registers_non_analytics_widgets(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/admin')->assertOk();

        $registered = Filament::getPanel('admin')->getWidgets();

        $this->assertContains(StatsOverview::class, $registered);
        $this->assertContains(MediaHubStats::class, $registered);
        $this->assertNotContains(HeatmapWeekHour::class, $registered);
        $this->assertNotContains(CategoryEngagementTable::class, $registered);
        $this->assertNotContains(GoogleReviewFunnel::class, $registered);
    }
}
