<?php

namespace App\Filament\Widgets;

use App\Models\Product;
use App\Support\AnalyticsRange;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;

/**
 * Per product: how long its detail modal stays open (product_view.meta.
 * seconds) vs how often it actually gets liked — flags "read a lot, liked by
 * nobody" (dwell in the top quartile of this result set, zero likes).
 * §2.2 ProductDwellTable.
 */
class ProductDwellTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 15;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        // Shared by the row query and the percentile-threshold query below.
        $perProduct = function ($base) use ($range) {
            $base->from('interactions')
                ->join('visits', 'visits.id', '=', 'interactions.visit_id')
                ->join('products', 'products.id', '=', 'interactions.interactable_id')
                ->where('interactions.interactable_type', Product::class)
                ->where('interactions.type', 'product_view')
                ->whereBetween('visits.started_at', [$range->from, $range->to])
                ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
                ->select('products.id', 'products.name')
                ->selectRaw('count(*) as opens')
                ->selectRaw("round(avg((interactions.meta->>'seconds')::numeric), 1) as avg_seconds")
                ->selectRaw('(select count(*) from votes where votes.product_id = products.id) as likes')
                ->groupBy('products.id', 'products.name');
        };

        return $table
            ->heading('Ürün Detay Süresi · '.$range->label())
            ->query(
                Product::query()
                    ->fromSub(function ($query) use ($perProduct) {
                        $query->fromSub($perProduct, 'base')
                            ->select(['base.id', 'base.name', 'base.opens', 'base.avg_seconds', 'base.likes'])
                            ->selectRaw('(base.avg_seconds >= pct.seconds_p75 and base.likes = 0) as read_not_liked')
                            // Postgres doesn't allow percentile_cont as a window
                            // function (OVER ()); a cross join to a one-row
                            // aggregate over the same set is the equivalent.
                            ->crossJoinSub(function ($pct) use ($perProduct) {
                                $pct->fromSub($perProduct, 'p')
                                    ->selectRaw('percentile_cont(0.75) within group (order by avg_seconds) as seconds_p75');
                            }, 'pct');
                        // Aliased "products" (matching the Product model's own
                        // table name) — see CategoryEngagementTable for why.
                    }, 'products')
            )
            ->defaultSort('avg_seconds', 'desc')
            ->columns([
                TextColumn::make('name')->label('Ürün'),
                TextColumn::make('opens')->label('Açılma')->sortable(),
                TextColumn::make('avg_seconds')->label('Ort. Süre (sn)')->sortable(),
                TextColumn::make('likes')->label('Beğeni')->sortable(),
                IconColumn::make('read_not_liked')
                    ->label('Uzun Okunup Beğenilmemiş')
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
