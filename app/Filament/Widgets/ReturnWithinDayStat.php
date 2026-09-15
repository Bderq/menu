<?php

namespace App\Filament\Widgets;

use App\Support\AnalyticsRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * Aynı ziyaretçi + masa, aynı iş günü içinde, ilk taramadan en az 30 dk sonra
 * QR'ı ikinci kez okutmuş mu — "ikinci sipariş niyeti" için bir proxy.
 * §2.1 ReturnWithinDayStat.
 */
class ReturnWithinDayStat extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 19;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $groups = DB::table(function ($q) use ($range) {
            $q->from('visits')
                ->whereNotNull('table_id')
                ->whereBetween('started_at', [$range->from, $range->to])
                ->when($range->storeId, fn ($qq) => $qq->where('store_id', $range->storeId))
                ->selectRaw('visitor_id, table_id')
                ->selectRaw("date(started_at - interval '6 hours') as business_date")
                ->selectRaw('started_at')
                ->selectRaw(
                    "lag(started_at) over (partition by visitor_id, table_id, date(started_at - interval '6 hours') order by started_at) as prev_started_at"
                );
        }, 'v')
            ->select('visitor_id', 'table_id', 'business_date')
            ->selectRaw("bool_or(prev_started_at is not null and started_at - prev_started_at >= interval '30 minutes') as returned")
            ->groupBy('visitor_id', 'table_id', 'business_date')
            ->get();

        $total = $groups->count();
        $returned = $groups->where('returned', true)->count();
        $rate = $total > 0 ? round($returned / $total * 100, 1) : 0.0;

        return [
            Stat::make('İkinci Sipariş Niyeti', "%{$rate}")
                ->description("{$returned} / {$total} masa-kişi-gün · aynı iş günü, 30+ dk sonra QR'ı tekrar okuttu")
                ->descriptionIcon('heroicon-m-arrow-path')
                ->color('primary'),
        ];
    }
}
