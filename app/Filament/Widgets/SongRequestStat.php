<?php

namespace App\Filament\Widgets;

use App\Models\SongRequest;
use App\Support\AnalyticsRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * §2.4 SongRequestStat — aralıkta istek sayısı, kabul (queued_at) oranı,
 * en yoğun saat.
 */
class SongRequestStat extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 21;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $base = SongRequest::query()
            ->whereBetween('created_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('store_id', $range->storeId));

        $total = (clone $base)->count();
        $queued = (clone $base)->whereNotNull('queued_at')->count();
        $rate = $total > 0 ? round($queued / $total * 100, 1) : 0.0;

        $peakHour = (clone $base)
            ->selectRaw('extract(hour from created_at)::int as hour')
            ->selectRaw('count(*) as cnt')
            ->groupBy('hour')
            ->orderByDesc('cnt')
            ->first();

        return [
            Stat::make('Şarkı İsteği', $total)
                ->description($range->label())
                ->descriptionIcon('heroicon-m-musical-note')
                ->color('primary'),
            Stat::make('Kabul Oranı', "%{$rate}")
                ->description("{$queued} / {$total} sıraya eklendi")
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),
            Stat::make('En Yoğun Saat', $peakHour ? sprintf('%02d:00', $peakHour->hour) : '—')
                ->description($peakHour ? "{$peakHour->cnt} istek" : 'Veri yok')
                ->descriptionIcon('heroicon-m-clock')
                ->color('gray'),
        ];
    }
}
