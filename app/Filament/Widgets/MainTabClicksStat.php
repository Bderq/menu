<?php

namespace App\Filament\Widgets;

use App\Support\AnalyticsRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * Üst sekmeler (Kampanyalar / Yiyecek / İçecek): toplam tıklama ve "ilk tıklama"
 * (oturumda sekmeye ilk basılan yer). Sayfa Kampanyalar sekmesiyle açıldığı için
 * ilk tıklama hep bir geçiştir. `tab` olayı Menu/Index.jsx'ten gelir.
 */
class MainTabClicksStat extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 9;

    protected int|string|array $columnSpan = 'full';

    private const TABS = [
        'campaign' => ['Kampanyalar', 'heroicon-m-megaphone', 'primary'],
        'food' => ['Yiyecek', 'heroicon-m-cake', 'warning'],
        'drink' => ['İçecek', 'heroicon-m-beaker', 'info'],
    ];

    protected function getStats(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $rows = DB::query()
            ->fromSub(function ($q) use ($range) {
                $q->from('interactions')
                    ->join('visits', 'visits.id', '=', 'interactions.visit_id')
                    ->where('interactions.type', 'tab')
                    ->whereBetween('visits.started_at', [$range->from, $range->to])
                    ->when($range->storeId, fn ($qq) => $qq->where('visits.store_id', $range->storeId))
                    ->selectRaw("interactions.meta->>'tab' as tab")
                    ->selectRaw('row_number() over (partition by interactions.visit_id order by interactions.created_at asc, interactions.id asc) as rn');
            }, 't')
            ->select('tab')
            ->selectRaw('count(*) as clicks')
            ->selectRaw('count(*) filter (where rn = 1) as first_clicks')
            ->groupBy('tab')
            ->get()
            ->keyBy('tab');

        $totalFirst = (int) $rows->sum('first_clicks');

        $stats = [];
        foreach (self::TABS as $key => [$label, $icon, $color]) {
            $clicks = (int) ($rows[$key]->clicks ?? 0);
            $first = (int) ($rows[$key]->first_clicks ?? 0);
            $share = $totalFirst > 0 ? round($first / $totalFirst * 100) : 0;

            $stats[] = Stat::make("{$label} · Tıklama", $clicks)
                ->description("{$first} kez ilk tıklama (%{$share})")
                ->descriptionIcon($icon)
                ->color($color);
        }

        return $stats;
    }
}
