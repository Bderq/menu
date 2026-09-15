<?php

namespace App\Filament\Widgets;

use App\Models\Category;
use App\Support\AnalyticsRange;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;

/**
 * Most common "category A → category B" transitions within a session — a
 * table rather than an actual Sankey diagram, no charting library needed for
 * it. §2.2 CategoryFlowSankey.
 */
class CategoryFlowTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 13;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        return $table
            ->heading('En Sık Kategori Geçişleri · '.$range->label())
            ->query(
                Category::query()
                    ->fromSub(function ($query) use ($range) {
                        $query->fromSub(function ($sub) use ($range) {
                            $sub->from('interactions')
                                ->join('visits', 'visits.id', '=', 'interactions.visit_id')
                                ->where('interactions.type', 'view')
                                ->where('interactions.interactable_type', Category::class)
                                ->whereBetween('visits.started_at', [$range->from, $range->to])
                                ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
                                ->selectRaw('interactions.visit_id')
                                ->selectRaw('interactions.interactable_id as category_id')
                                ->selectRaw('lag(interactions.interactable_id) over (partition by interactions.visit_id order by interactions.created_at asc) as prev_category_id');
                        }, 'ordered')
                            ->whereNotNull('prev_category_id')
                            ->whereColumn('prev_category_id', '<>', 'category_id')
                            ->select(['prev_category_id', 'category_id'])
                            ->selectRaw('count(*) as transitions')
                            // Synthetic unique id (a category can be the "from"
                            // side of several pairs, so its own id repeats) —
                            // computed here, inside the subquery aliased
                            // "categories" below, so Filament's own appended
                            // ORDER BY "categories"."id" tie-break has a real
                            // column to reference instead of erroring.
                            ->selectRaw('(prev_category_id * 1000000 + category_id) as id')
                            ->groupBy('prev_category_id', 'category_id')
                            ->orderByDesc('transitions')
                            ->limit(15);
                        // Aliased "categories" (matching the Category model's own
                        // table name), not something else — see the comment above.
                    }, 'categories')
                    ->join('categories as from_cat', 'from_cat.id', '=', 'categories.prev_category_id')
                    ->join('categories as to_cat', 'to_cat.id', '=', 'categories.category_id')
                    ->select([
                        'categories.id',
                        'from_cat.name as from_name',
                        'to_cat.name as to_name',
                        'categories.transitions',
                    ])
            )
            ->defaultSort('transitions', 'desc')
            ->columns([
                TextColumn::make('from_name')->label('Kategori'),
                TextColumn::make('to_name')->label('→ Sonra Bakılan'),
                TextColumn::make('transitions')->label('Geçiş Sayısı')->sortable(),
            ])
            ->paginated(false)
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([BulkActionGroup::make([])]);
    }
}
