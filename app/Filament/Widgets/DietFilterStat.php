<?php

namespace App\Filament\Widgets;

use App\Models\Visit;
use App\Support\AnalyticsRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * Diyet filtresi kullanımı: oturumların yüzde kaçı vegan/vejetaryen/
 * glütensiz filtrelerinden en az birini açtı. §2.3 DietFilterStat.
 */
class DietFilterStat extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 11;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $totalSessions = Visit::query()
            ->whereBetween('started_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('store_id', $range->storeId))
            ->count();

        // "Used a filter at any point in the session" — a visit counts once
        // even if it toggled the filter on and off several times.
        $rows = DB::table('interactions')
            ->join('visits', 'visits.id', '=', 'interactions.visit_id')
            ->where('interactions.type', 'filter')
            ->whereBetween('visits.started_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
            ->select('interactions.visit_id', 'interactions.meta')
            ->get();

        // NOT `$vegan = $vegetarian = ... = collect()` — PHP's chained
        // assignment would hand all four variables the SAME Collection
        // object (objects assign by reference), so a push to one silently
        // shows up in every other's count() too. Each needs its own instance.
        $vegan = collect();
        $vegetarian = collect();
        $glutenFree = collect();
        $any = collect();

        foreach ($rows->groupBy('visit_id') as $visitId => $events) {
            $flags = ['vegan' => false, 'vegetarian' => false, 'glutenFree' => false];
            foreach ($events as $event) {
                $meta = json_decode($event->meta ?? '{}', true) ?: [];
                foreach ($flags as $key => $value) {
                    if (! empty($meta[$key])) {
                        $flags[$key] = true;
                    }
                }
            }
            if ($flags['vegan']) {
                $vegan->push($visitId);
            }
            if ($flags['vegetarian']) {
                $vegetarian->push($visitId);
            }
            if ($flags['glutenFree']) {
                $glutenFree->push($visitId);
            }
            if (in_array(true, $flags, true)) {
                $any->push($visitId);
            }
        }

        $anyRate = $totalSessions > 0 ? round($any->count() / $totalSessions * 100, 1) : 0.0;

        return [
            Stat::make('Filtre Kullanan Oturum', "%{$anyRate}")
                ->description("{$any->count()} / {$totalSessions} oturum")
                ->descriptionIcon('heroicon-m-funnel')
                ->color('primary'),
            Stat::make('Vegan', $vegan->count())
                ->description('Vegan filtresi açıldı')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),
            Stat::make('Vejetaryen', $vegetarian->count())
                ->description('Vejetaryen filtresi açıldı')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),
            Stat::make('Glütensiz', $glutenFree->count())
                ->description('Glütensiz filtresi açıldı')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),
        ];
    }
}
