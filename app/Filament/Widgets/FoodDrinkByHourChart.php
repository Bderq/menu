<?php

namespace App\Filament\Widgets;

use App\Models\Category;
use App\Support\AnalyticsRange;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Facades\DB;

/**
 * Hour-of-day interest share across Food / Drink / Alcohol-free (a separate
 * series from the rest of Drink, per §10 decisions), from heartbeat time
 * spent per category. Category depth is a fixed 3 levels here — sub (what's
 * actually tracked) → group → root (type=food/drink) — so a plain two-level
 * self-join is enough, no recursive CTE needed. §2.3 FoodDrinkByHourChart.
 */
class FoodDrinkByHourChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 16;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    public function getHeading(): string
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        return 'Saate Göre Yiyecek/İçecek İlgisi · '.$range->label();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $rows = DB::table('interactions')
            ->join('visits', 'visits.id', '=', 'interactions.visit_id')
            ->join('categories as sub', 'sub.id', '=', 'interactions.interactable_id')
            ->join('categories as grp', 'grp.id', '=', 'sub.parent_id')
            ->join('categories as root', 'root.id', '=', 'grp.parent_id')
            ->where('interactions.type', 'heartbeat')
            ->where('interactions.interactable_type', Category::class)
            ->whereIn('root.type', ['food', 'drink'])
            ->whereBetween('visits.started_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
            ->selectRaw('extract(hour from interactions.created_at)::int as hour')
            ->selectRaw('root.type as main_type')
            ->selectRaw("(grp.name = 'Alkolsüz') as is_alcohol_free")
            ->selectRaw('count(*) as cnt')
            ->groupBy('hour', 'main_type', 'is_alcohol_free')
            ->get();

        $food = $drink = $alcoholFree = array_fill(0, 24, 0);
        foreach ($rows as $row) {
            $hour = (int) $row->hour;
            if ($row->main_type === 'food') {
                $food[$hour] += (int) $row->cnt;
            } elseif ($row->is_alcohol_free) {
                $alcoholFree[$hour] += (int) $row->cnt;
            } else {
                $drink[$hour] += (int) $row->cnt;
            }
        }

        // İş günü 06:00'da başlayıp 05:59'da biter → eksen 06..23, 00..05.
        $hours = array_merge(range(6, 23), range(0, 5));

        $foodShare = $drinkShare = $alcoholFreeShare = [];
        foreach ($hours as $hour) {
            $total = $food[$hour] + $drink[$hour] + $alcoholFree[$hour];
            $foodShare[] = $total > 0 ? round($food[$hour] / $total * 100, 1) : 0.0;
            $drinkShare[] = $total > 0 ? round($drink[$hour] / $total * 100, 1) : 0.0;
            $alcoholFreeShare[] = $total > 0 ? round($alcoholFree[$hour] / $total * 100, 1) : 0.0;
        }

        return [
            'labels' => array_map(fn ($h) => sprintf('%02d:00', $h), $hours),
            'datasets' => [
                ['label' => 'Yiyecek', 'data' => $foodShare, 'backgroundColor' => '#f97316'],
                ['label' => 'İçecek (Alkollü)', 'data' => $drinkShare, 'backgroundColor' => '#8b5cf6'],
                ['label' => 'Alkolsüz', 'data' => $alcoholFreeShare, 'backgroundColor' => '#22c55e'],
            ],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['stacked' => true],
                'y' => ['stacked' => true, 'beginAtZero' => true, 'max' => 100],
            ],
            'plugins' => ['legend' => ['display' => true]],
        ];
    }
}
