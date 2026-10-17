<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasAnalyticsFilters;
use App\Filament\Widgets\AnalyticsStats;
use App\Filament\Widgets\CampaignFunnelTable;
use App\Filament\Widgets\GoogleReviewFunnel;
use App\Filament\Widgets\GuestMessagesByHourTable;
use App\Filament\Widgets\HeatmapWeekHour;
use App\Filament\Widgets\ReturningVisitorStat;
use App\Filament\Widgets\ReturnWithinDayStat;
use App\Filament\Widgets\SongRequestStat;
use App\Filament\Widgets\SongVoteTable;
use App\Filament\Widgets\TableQrActivityTable;
use App\Filament\Widgets\TopInteractionsTable;
use App\Filament\Widgets\TopLikesTable;
use App\Filament\Widgets\VisitorSourcesTable;
use App\Filament\Widgets\VisitsTrendChart;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;

class AnalyticsDashboard extends Dashboard
{
    use HasAnalyticsFilters, HasFiltersForm {
        HasAnalyticsFilters::filtersForm insteadof HasFiltersForm;
    }

    protected static string $routePath = '/analytics';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $title = 'Menü Analitiği';

    protected static ?string $navigationLabel = 'Analitik';

    protected static ?int $navigationSort = 1;

    public function getWidgets(): array
    {
        return [
            // 2.1 Zaman ve Yoğunluk
            AnalyticsStats::class,
            VisitsTrendChart::class,
            HeatmapWeekHour::class,
            TableQrActivityTable::class,
            ReturnWithinDayStat::class,
            // 2.4 Kampanya ve Mesaj
            TopInteractionsTable::class,
            CampaignFunnelTable::class,
            SongRequestStat::class,
            SongVoteTable::class,
            // 2.5 Sadakat ve Memnuniyet
            ReturningVisitorStat::class,
            VisitorSourcesTable::class,
            GoogleReviewFunnel::class,
            GuestMessagesByHourTable::class,
            TopLikesTable::class,
        ];
    }
}
