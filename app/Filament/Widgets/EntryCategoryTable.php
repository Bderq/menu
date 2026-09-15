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
 * Which category a session lands on first — the menu's real "front door",
 * as opposed to whatever the tab defaults to. §2.2 EntryCategoryTable.
 */
class EntryCategoryTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 12;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        return $table
            ->heading('İlk Görülen Kategori · '.$range->label())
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
                                ->selectRaw('interactions.interactable_id as category_id')
                                ->selectRaw('row_number() over (partition by interactions.visit_id order by interactions.created_at asc) as rn');
                        }, 'first_views')
                            ->where('rn', 1)
                            ->select('category_id')
                            ->selectRaw('count(*) as entries')
                            ->groupBy('category_id');
                    }, 'entry_stats')
                    ->join('categories', 'categories.id', '=', 'entry_stats.category_id')
                    ->select(['categories.id', 'categories.name', 'entry_stats.entries'])
            )
            ->defaultSort('entries', 'desc')
            ->columns([
                TextColumn::make('name')->label('Kategori'),
                TextColumn::make('entries')->label('İlk Görülme Sayısı')->sortable(),
            ])
            ->paginated([5, 10, 25])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([BulkActionGroup::make([])]);
    }
}
