<?php

namespace App\Filament\Widgets;

use App\Models\StoreTable;
use App\Support\AnalyticsRange;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;

/**
 * §2.5 GuestMessagesByHourTable — masa kırılımı (§4'te eklenen guest_messages.
 * table_id üzerinden) + o masadan gelen mesajların en yoğun saati.
 */
class GuestMessagesByHourTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 23;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        return $table
            ->heading('Ses Ver Mesajları — Masa ve Saat · '.$range->label())
            ->query(
                StoreTable::query()
                    ->fromSub(function ($query) use ($range) {
                        $query->fromSub(function ($base) use ($range) {
                            $base->from('guest_messages')
                                ->whereNotNull('table_id')
                                ->whereBetween('created_at', [$range->from, $range->to])
                                ->when($range->storeId, fn ($q) => $q->where('store_id', $range->storeId))
                                ->selectRaw('table_id')
                                ->selectRaw('extract(hour from created_at)::int as hour')
                                ->selectRaw('count(*) as cnt')
                                ->groupBy('table_id', 'hour');
                        }, 'by_hour')
                            ->select('table_id')
                            ->selectRaw('sum(cnt) as total')
                            // En yoğun saat: bu masa için en çok mesajın geldiği saat
                            // dilimi — count'a göre sıralayıp ilkini almak için
                            // distinct on (Postgres'e özgü, testler Postgres'te).
                            ->selectRaw(
                                '(array_agg(hour order by cnt desc))[1] as peak_hour'
                            )
                            ->groupBy('table_id');
                    }, 'stats')
                    ->join('store_tables', 'store_tables.id', '=', 'stats.table_id')
                    ->select(['store_tables.id', 'store_tables.name', 'stats.total', 'stats.peak_hour'])
            )
            ->defaultSort('total', 'desc')
            ->columns([
                TextColumn::make('name')->label('Masa'),
                TextColumn::make('total')->label('Mesaj Sayısı')->sortable(),
                TextColumn::make('peak_hour')
                    ->label('En Yoğun Saat')
                    ->formatStateUsing(fn ($state) => $state !== null ? sprintf('%02d:00', $state) : '—'),
            ])
            ->paginated([10, 25, 50])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([BulkActionGroup::make([])]);
    }
}
