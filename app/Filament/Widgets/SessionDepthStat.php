<?php

namespace App\Filament\Widgets;

use App\Models\Category;
use App\Support\AnalyticsRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * "Sığ vs derin" gezinme: bir oturumda kaç farklı kategori görüldü, kaç ürün
 * detayı açıldı. §2.2 SessionDepthStat.
 */
class SessionDepthStat extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 10;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $rows = DB::table('interactions')
            ->join('visits', 'visits.id', '=', 'interactions.visit_id')
            ->whereBetween('visits.started_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
            ->select('interactions.visit_id')
            ->selectRaw("count(distinct interactions.interactable_id) filter (where interactions.type = 'view' and interactions.interactable_type = ?) as categories_viewed", [Category::class])
            ->selectRaw("count(*) filter (where interactions.type = 'product_view') as products_viewed")
            ->groupBy('interactions.visit_id')
            ->havingRaw("count(distinct interactions.interactable_id) filter (where interactions.type = 'view' and interactions.interactable_type = ?) > 0", [Category::class])
            ->get();

        $sessions = $rows->count();
        $avgCategories = $sessions > 0 ? round($rows->avg('categories_viewed'), 1) : 0.0;
        $avgProducts = $sessions > 0 ? round($rows->avg('products_viewed'), 1) : 0.0;
        // "Derin" gezinme: 3+ farklı kategori görülmüş bir oturum.
        $deep = $rows->where('categories_viewed', '>=', 3)->count();
        $deepRate = $sessions > 0 ? round($deep / $sessions * 100, 1) : 0.0;

        return [
            Stat::make('Ort. Görülen Kategori', $avgCategories)
                ->description('Gezinen oturum başına')
                ->descriptionIcon('heroicon-m-squares-2x2')
                ->color('primary'),
            Stat::make('Ort. Açılan Ürün Detayı', $avgProducts)
                ->description('Gezinen oturum başına')
                ->descriptionIcon('heroicon-m-cursor-arrow-ripple')
                ->color('primary'),
            Stat::make('Derin Gezinme', "%{$deepRate}")
                ->description("{$deep} / {$sessions} oturum · 3+ kategori gördü")
                ->descriptionIcon('heroicon-m-arrows-pointing-out')
                ->color('success'),
        ];
    }
}
