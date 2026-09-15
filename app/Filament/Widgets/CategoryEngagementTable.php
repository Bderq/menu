<?php

namespace App\Filament\Widgets;

use App\Models\Category;
use App\Support\AnalyticsRange;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;

/**
 * Per category: how much it's viewed/lingered on vs actually clicked into —
 * flags the "read but not tapped" case (avg dwell in the top quartile, clicks
 * in the bottom quartile, both computed over this same result set).
 * §2.2 CategoryEngagementTable.
 */
class CategoryEngagementTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 14;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        // Shared by the row query and the percentile-threshold query below —
        // both need the exact same per-category views/clicks/avg_duration set.
        $perCategory = function ($base) use ($range) {
            $base->from('interactions')
                ->join('visits', 'visits.id', '=', 'interactions.visit_id')
                ->join('categories', 'categories.id', '=', 'interactions.interactable_id')
                ->where('interactions.interactable_type', Category::class)
                ->whereIn('interactions.type', ['view', 'heartbeat', 'click'])
                ->whereBetween('visits.started_at', [$range->from, $range->to])
                ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
                ->select('categories.id', 'categories.name')
                ->selectRaw("count(*) filter (where interactions.type = 'view') as views")
                ->selectRaw("count(*) filter (where interactions.type = 'click') as clicks")
                ->selectRaw(
                    "case when count(distinct interactions.visit_id) filter (where interactions.type = 'heartbeat') > 0 ".
                    "then round(coalesce(sum(interactions.duration_seconds) filter (where interactions.type = 'heartbeat'), 0)::numeric ".
                    "/ count(distinct interactions.visit_id) filter (where interactions.type = 'heartbeat'), 1) ".
                    'else 0 end as avg_duration'
                )
                ->groupBy('categories.id', 'categories.name');
        };

        return $table
            ->heading('Kategori Etkileşimi · '.$range->label())
            ->query(
                Category::query()
                    ->fromSub(function ($query) use ($perCategory) {
                        $query->fromSub($perCategory, 'base')
                            ->select(['base.id', 'base.name', 'base.views', 'base.clicks', 'base.avg_duration'])
                            ->selectRaw(
                                '(base.avg_duration > 0 '.
                                'and base.avg_duration >= pct.duration_p75 '.
                                'and base.clicks <= pct.clicks_p25) as reads_not_clicked'
                            )
                            // Postgres doesn't allow percentile_cont as a window
                            // function (OVER ()); a cross join to a one-row
                            // aggregate over the same set is the equivalent.
                            ->crossJoinSub(function ($pct) use ($perCategory) {
                                $pct->fromSub($perCategory, 'p')
                                    ->selectRaw('percentile_cont(0.75) within group (order by avg_duration) as duration_p75')
                                    ->selectRaw('percentile_cont(0.25) within group (order by clicks) as clicks_p25');
                            }, 'pct');
                        // Aliased "categories" (matching the Category model's
                        // own table name) — Filament's table widget appends its
                        // own tie-break ORDER BY "categories"."id", which only
                        // resolves if the FROM clause has something by that name.
                    }, 'categories')
            )
            ->defaultSort('avg_duration', 'desc')
            ->columns([
                TextColumn::make('name')->label('Kategori'),
                TextColumn::make('views')->label('Görüntüleme')->sortable(),
                TextColumn::make('avg_duration')->label('Ort. Süre (sn)')->sortable(),
                TextColumn::make('clicks')->label('Tıklama')->sortable(),
                IconColumn::make('reads_not_clicked')
                    ->label('Okunuyor, Tıklanmıyor')
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->trueColor('warning')
                    ->falseIcon('heroicon-o-minus'),
            ])
            ->paginated([10, 25, 50])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([BulkActionGroup::make([])]);
    }
}
