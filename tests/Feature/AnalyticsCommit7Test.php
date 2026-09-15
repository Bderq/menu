<?php

namespace Tests\Feature;

use App\Filament\Pages\AnalyticsDashboard;
use App\Filament\Widgets\GoogleReviewFunnel;
use App\Filament\Widgets\GuestMessagesByHourTable;
use App\Filament\Widgets\HeatmapWeekHour;
use App\Filament\Widgets\ReturningVisitorStat;
use App\Filament\Widgets\ReturnWithinDayStat;
use App\Filament\Widgets\SongRequestStat;
use App\Filament\Widgets\TableQrActivityTable;
use App\Filament\Widgets\VisitorSourcesTable;
use App\Models\GoogleReviewInteraction;
use App\Models\GuestMessage;
use App\Models\SongRequest;
use App\Models\Store;
use App\Models\StoreTable;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AnalyticsCommit7Test extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private StoreTable $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->store = Store::create([
            'name' => 'Görükle', 'slug' => 'gorukle', 'theme_color' => '#ffb000',
            'google_review_url' => 'https://g.page/r/test/review',
        ]);
        $this->table = StoreTable::create(['store_id' => $this->store->id, 'name' => 'Masa 7']);
    }

    private function visitor(): Visitor
    {
        return Visitor::create(['uuid' => (string) Str::uuid(), 'last_seen_at' => now()]);
    }

    public function test_dashboard_page_renders(): void
    {
        $this->get(AnalyticsDashboard::getUrl())->assertOk()->assertSee('Menü Analitiği');
    }

    public function test_heatmap_week_hour_renders(): void
    {
        Visit::create(['visitor_id' => $this->visitor()->id, 'store_id' => $this->store->id, 'started_at' => now()]);

        Livewire::test(HeatmapWeekHour::class, ['pageFilters' => ['range' => '7d']])->assertOk();
    }

    public function test_table_qr_activity_reports_scans_and_avg_duration(): void
    {
        $visitor = $this->visitor();
        Visit::create([
            'visitor_id' => $visitor->id, 'store_id' => $this->store->id, 'table_id' => $this->table->id,
            'started_at' => now()->subMinutes(10), 'ended_at' => now()->subMinutes(5),
        ]);

        Livewire::test(TableQrActivityTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('Masa 7');
    }

    public function test_return_within_day_stat_detects_second_scan_after_30_minutes(): void
    {
        $visitor = $this->visitor();
        // Same visitor, same table, same business day, 40 min apart -> counts as return.
        Visit::create(['visitor_id' => $visitor->id, 'store_id' => $this->store->id, 'table_id' => $this->table->id, 'started_at' => now()->subHours(2)]);
        Visit::create(['visitor_id' => $visitor->id, 'store_id' => $this->store->id, 'table_id' => $this->table->id, 'started_at' => now()->subHours(2)->addMinutes(40)]);

        Livewire::test(ReturnWithinDayStat::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('%100');
    }

    public function test_song_request_stat_computes_accept_rate(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $message = GuestMessage::create(['store_id' => $this->store->id, 'ip_address' => '127.0.0.1', 'content' => "İstek {$i}"]);
            SongRequest::create([
                'guest_message_id' => $message->id, 'store_id' => $this->store->id,
                'artist' => 'Queen', 'title' => 'Bohemian Rhapsody', 'candidates' => [],
                'status' => SongRequest::STATUS_QUEUED, 'queued_at' => $i === 0 ? now() : null,
            ]);
        }

        Livewire::test(SongRequestStat::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('%50');
    }

    public function test_returning_visitor_stat_counts_multi_day_visitors(): void
    {
        $returning = $this->visitor();
        Visit::create(['visitor_id' => $returning->id, 'store_id' => $this->store->id, 'started_at' => now()->subDays(3)]);
        Visit::create(['visitor_id' => $returning->id, 'store_id' => $this->store->id, 'started_at' => now()]);

        $oneTime = $this->visitor();
        Visit::create(['visitor_id' => $oneTime->id, 'store_id' => $this->store->id, 'started_at' => now()]);

        Livewire::test(ReturningVisitorStat::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('%50');
    }

    public function test_visitor_sources_table_reports_returning_share(): void
    {
        $visitor = $this->visitor();
        Visit::create(['visitor_id' => $visitor->id, 'store_id' => $this->store->id, 'started_at' => now()->subDay(), 'referer_host' => 'instagram.com']);
        Visit::create(['visitor_id' => $visitor->id, 'store_id' => $this->store->id, 'started_at' => now(), 'referer_host' => 'instagram.com']);

        Livewire::test(VisitorSourcesTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('instagram.com')
            ->assertSeeText('%50 dönen');
    }

    public function test_guest_messages_by_hour_table_groups_by_table(): void
    {
        GuestMessage::create(['store_id' => $this->store->id, 'table_id' => $this->table->id, 'ip_address' => '127.0.0.1', 'content' => 'test 1']);
        GuestMessage::create(['store_id' => $this->store->id, 'table_id' => $this->table->id, 'ip_address' => '127.0.0.1', 'content' => 'test 2']);

        Livewire::test(GuestMessagesByHourTable::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('Masa 7')
            ->assertSeeText('2');
    }

    public function test_google_review_funnel_computes_distinct_visitor_rates(): void
    {
        $accepted = $this->visitor();
        GoogleReviewInteraction::create([
            'visitor_id' => $accepted->id, 'store_id' => $this->store->id,
            'status' => 'accepted', 'google_redirected' => true, 'showed_at' => now(), 'responded_at' => now(),
        ]);

        $unanswered = $this->visitor();
        GoogleReviewInteraction::create([
            'visitor_id' => $unanswered->id, 'store_id' => $this->store->id,
            'status' => 'showed', 'showed_at' => now(),
        ]);

        Livewire::test(GoogleReviewFunnel::class, ['pageFilters' => ['range' => '7d']])
            ->assertOk()
            ->assertSeeText('%50');
    }

    public function test_google_review_funnel_shows_passive_notice_when_store_has_no_url(): void
    {
        $floyd = Store::create(['name' => 'Floyd', 'slug' => 'floyd', 'theme_color' => '#000']);

        Livewire::test(GoogleReviewFunnel::class, ['pageFilters' => ['range' => '7d', 'store_id' => $floyd->id]])
            ->assertOk()
            ->assertSeeText('Pasif');
    }
}
