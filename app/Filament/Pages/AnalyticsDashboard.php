<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasAnalyticsFilters;
use App\Filament\Widgets\AnalyticsStats;
use App\Filament\Widgets\CampaignFunnelTable;
use App\Filament\Widgets\TopInteractionsTable;
use App\Filament\Widgets\TopLikesTable;
use App\Filament\Widgets\TopTablesTable;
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
            AnalyticsStats::class,
            VisitsTrendChart::class,
            TopInteractionsTable::class,
            TopLikesTable::class,
            TopTablesTable::class,
            VisitorSourcesTable::class,
            CampaignFunnelTable::class,
        ];
    }
}
