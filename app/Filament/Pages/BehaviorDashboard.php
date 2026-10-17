<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasAnalyticsFilters;
use App\Filament\Widgets\CategoryEngagementTable;
use App\Filament\Widgets\DietFilterStat;
use App\Filament\Widgets\DrawerOpenStat;
use App\Filament\Widgets\FoodDrinkByHourChart;
use App\Filament\Widgets\MainTabClicksStat;
use App\Filament\Widgets\PosterFunnelTable;
use App\Filament\Widgets\ProductDwellTable;
use App\Filament\Widgets\SessionDepthStat;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;

class BehaviorDashboard extends Dashboard
{
    use HasAnalyticsFilters, HasFiltersForm {
        HasAnalyticsFilters::filtersForm insteadof HasFiltersForm;
    }

    protected static string $routePath = '/behavior';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass-circle';

    protected static ?string $title = 'Müşteri Davranışı';

    protected static ?string $navigationLabel = 'Davranış';

    protected static ?int $navigationSort = 2;

    public function getWidgets(): array
    {
        return [
            MainTabClicksStat::class,
            SessionDepthStat::class,
            DietFilterStat::class,
            DrawerOpenStat::class,
            CategoryEngagementTable::class,
            FoodDrinkByHourChart::class,
            ProductDwellTable::class,
            PosterFunnelTable::class,
        ];
    }
}
