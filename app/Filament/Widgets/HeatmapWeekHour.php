<?php

namespace App\Filament\Widgets;

use App\Models\Visit;
use App\Support\AnalyticsRange;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Gün × saat oturum yoğunluğu — bir gerçek "heatmap" chart tipi/eklentisi
 * gerektirmeden 7 seri (haftanın günleri) × 24 saat gruplu bar chart olarak.
 * Gün ekseni "iş günü" (06:00 kayması) kullanıyor — 01:00'daki bir oturum bir
 * önceki gecenin vardiyasına sayılır; saat ekseni ise gerçek saat (personel
 * planlaması için 23:00 Cuma ile 01:00 Cumartesi farklı anlar taşıyor).
 * §2.1 HeatmapWeekHour.
 */
class HeatmapWeekHour extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 17;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '340px';

    private const DAYS = ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'];

    private const COLORS = ['#3b82f6', '#22c55e', '#f97316', '#a855f7', '#ef4444', '#eab308', '#06b6d4'];

    public function getHeading(): string
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        return 'Gün × Saat Yoğunluk · '.$range->label();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $rows = Visit::query()
            ->whereBetween('started_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('store_id', $range->storeId))
            ->selectRaw("extract(dow from (started_at - interval '6 hours'))::int as dow")
            ->selectRaw('extract(hour from started_at)::int as hour')
            ->selectRaw('count(*) as sessions')
            ->groupBy('dow', 'hour')
            ->get();

        // matrix[dow][hour] = sessions
        $matrix = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($rows as $row) {
            $matrix[(int) $row->dow][(int) $row->hour] = (int) $row->sessions;
        }

        // İş günü 06:00'da başlayıp 05:59'da biter → eksen 06..23, 00..05.
        $hours = array_merge(range(6, 23), range(0, 5));

        $datasets = [];
        foreach (self::DAYS as $dow => $label) {
            $datasets[] = [
                'label' => $label,
                'data' => array_map(fn ($h) => $matrix[$dow][$h], $hours),
                'backgroundColor' => self::COLORS[$dow],
            ];
        }

        return [
            'labels' => array_map(fn ($h) => sprintf('%02d', $h), $hours),
            'datasets' => $datasets,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
            'plugins' => ['legend' => ['display' => true, 'position' => 'bottom']],
        ];
    }
}
