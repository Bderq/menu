<?php

namespace App\Filament\Widgets;

use App\Support\AnalyticsRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * §2.5 ReturningVisitorStat — aralıkta ≥2 farklı iş gününde gelen ziyaretçi
 * %'si; medyan dönüş aralığı (gün).
 */
class ReturningVisitorStat extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 22;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $visitorDays = DB::table('visits')
            ->whereBetween('started_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('store_id', $range->storeId))
            // Guests without consent hash to a new anonymous visitor every day: they can't "return".
            ->whereNotNull('visitor_id')
            ->whereNotIn('visitor_id', DB::table('visitors')->where('is_anonymous', true)->select('id'))
            ->selectRaw('visitor_id')
            ->selectRaw("date(started_at - interval '6 hours') as business_date")
            ->distinct()
            ->orderBy('visitor_id')
            ->orderBy('business_date')
            ->get();

        $byVisitor = $visitorDays->groupBy('visitor_id');
        $totalVisitors = $byVisitor->count();

        $gaps = [];
        $returning = 0;
        foreach ($byVisitor as $days) {
            if ($days->count() < 2) {
                continue;
            }
            $returning++;
            $dates = $days->pluck('business_date')->map(fn ($d) => \Carbon\CarbonImmutable::parse($d))->sort()->values();
            for ($i = 1; $i < $dates->count(); $i++) {
                $gaps[] = $dates[$i - 1]->diffInDays($dates[$i]);
            }
        }

        sort($gaps);
        $medianGap = count($gaps) > 0 ? $gaps[intdiv(count($gaps), 2)] : null;
        $rate = $totalVisitors > 0 ? round($returning / $totalVisitors * 100, 1) : 0.0;

        return [
            Stat::make('Dönen Ziyaretçi', "%{$rate}")
                ->description("{$returning} / {$totalVisitors} kişi · en az 2 farklı iş gününde geldi")
                ->descriptionIcon('heroicon-m-arrow-path-rounded-square')
                ->color('primary'),
            Stat::make('Medyan Dönüş Aralığı', $medianGap !== null ? "{$medianGap} gün" : '—')
                ->description('Dönen ziyaretçiler için')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color('gray'),
        ];
    }
}
