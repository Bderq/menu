<?php

namespace App\Filament\Widgets;

use App\Models\Visit;
use App\Support\AnalyticsRange;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\DB;

class VisitorSourcesTable extends BaseWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        return $table
            ->heading('Ziyaretçi Kaynakları · '.$range->label())
            ->query(
                Visit::query()
                    ->fromSub(function ($query) use ($range) {
                        $query->from('visits')
                            ->select('referer_host', 'utm_source', DB::raw('count(*) as count'), DB::raw('MIN(id) as id'))
                            // "Dönen": bu ziyaret, o ziyaretçinin sistemdeki ilk
                            // ziyareti değil (daha küçük id'li başka bir visit'i var).
                            ->selectRaw(
                                'count(*) filter (where exists ('.
                                'select 1 from visits v2 where v2.visitor_id = visits.visitor_id and v2.id < visits.id'.
                                ' and not exists (select 1 from visitors vv where vv.id = visits.visitor_id and vv.is_anonymous)'.
                                ')) as returning_count'
                            )
                            ->whereBetween('started_at', [$range->from, $range->to])
                            ->when($range->storeId, fn ($q) => $q->where('store_id', $range->storeId))
                            ->groupBy('referer_host', 'utm_source');
                    }, 'visits')
            )
            ->defaultSort('count', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('referer_host')
                    ->label('Kaynak (Referer)')
                    ->placeholder('Doğrudan / QR')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('utm_source')
                    ->label('UTM Kaynağı')
                    ->placeholder('-')
                    ->badge()
                    ->color('success'),
                Tables\Columns\TextColumn::make('count')
                    ->label('Ziyaret Sayısı')
                    ->sortable()
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('returning_share')
                    ->label('Yeni vs Dönen')
                    ->state(fn ($record) => $record->count > 0
                        ? '%'.round($record->returning_count / $record->count * 100, 1).' dönen'
                        : '—')
                    ->badge()
                    ->color('gray'),
            ]);
    }
}
