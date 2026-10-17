<?php

namespace App\Filament\Widgets;

use App\Support\AnalyticsRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * Etkileşim çekmecesini (filtre / geri bildirim / anket) açan ziyaretçi ve oturum oranı.
 * `drawer_open` olayı MenuInteractionDrawer.jsx'ten gelir; çekmece içinde sekme
 * değiştirmek de aynı olayı ürettiği için olay sayısı değil, açan kişi/oturum sayılır.
 * Takip 2026-09-15'te başladı; öncesi oranı düşük gösterir.
 */
class DrawerOpenStat extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 10;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $row = DB::table('visits')
            ->whereBetween('visits.started_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
            ->selectRaw('count(*) as visits')
            ->selectRaw('count(distinct visits.visitor_id) as visitors')
            ->selectRaw("count(*) filter (where exists (select 1 from interactions i where i.visit_id = visits.id and i.type = 'drawer_open')) as opened_visits")
            ->selectRaw("count(distinct visits.visitor_id) filter (where exists (select 1 from interactions i where i.visit_id = visits.id and i.type = 'drawer_open')) as opened_visitors")
            ->first();

        $visits = (int) $row->visits;
        $visitors = (int) $row->visitors;
        $openedVisits = (int) $row->opened_visits;
        $openedVisitors = (int) $row->opened_visitors;

        $pct = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100, 1) : 0;

        return [
            Stat::make('Çekmeceyi Açan Kişi', $openedVisitors)
                ->description("%{$pct($openedVisitors, $visitors)} · {$visitors} ziyaretçiden")
                ->descriptionIcon('heroicon-m-user-group')
                ->color('primary'),
            Stat::make('Çekmeceyi Açan Oturum', $openedVisits)
                ->description("%{$pct($openedVisits, $visits)} · {$visits} oturumdan")
                ->descriptionIcon('heroicon-m-cursor-arrow-rays')
                ->color('info'),
        ];
    }
}
