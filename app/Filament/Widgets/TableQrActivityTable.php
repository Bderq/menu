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
 * Masa başına QR aktivitesi — eski adı "TableOccupancyTable" idi, §10.7
 * kararıyla düzeltildi: fiziksel doluluk ölçülemiyor (QR okutmayan misafir
 * görünmez), yalnızca QR tarama sıklığı ve tahmini devir hızı. §2.1.
 */
class TableQrActivityTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 18;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);
        $rangeDays = max(1, $range->from->diffInDays($range->to, true));

        return $table
            ->heading('Masa QR Aktivitesi (doluluk değil, tahmini) · '.$range->label())
            ->description('Yalnızca QR taraması ölçülebilir — QR okutmadan oturan misafir görünmez.')
            ->query(
                StoreTable::query()
                    ->fromSub(function ($query) use ($range, $rangeDays) {
                        $query->from('store_tables')
                            ->leftJoinSub(
                                function ($q) use ($range) {
                                    $q->from('visits')
                                        ->whereNotNull('table_id')
                                        ->whereBetween('started_at', [$range->from, $range->to])
                                        ->when($range->storeId, fn ($qq) => $qq->where('store_id', $range->storeId))
                                        ->selectRaw('table_id')
                                        ->selectRaw('count(*) as scans')
                                        ->selectRaw('avg(extract(epoch from (ended_at - started_at))) filter (where ended_at is not null) as avg_seconds')
                                        ->groupBy('table_id');
                                },
                                'v',
                                'v.table_id',
                                '=',
                                'store_tables.id'
                            )
                            ->when($range->storeId, fn ($q) => $q->where('store_tables.store_id', $range->storeId))
                            ->select([
                                'store_tables.id',
                                'store_tables.name',
                                'store_tables.location',
                            ])
                            ->selectRaw('coalesce(v.scans, 0) as scans')
                            ->selectRaw('round(coalesce(v.avg_seconds, 0)::numeric, 0) as avg_seconds')
                            ->selectRaw('round(coalesce(v.scans, 0) / ?, 1) as scans_per_day', [$rangeDays]);
                    }, 'store_tables')
            )
            ->defaultSort('scans', 'desc')
            ->columns([
                TextColumn::make('name')->label('Masa'),
                TextColumn::make('location')->label('Konum')->placeholder('—'),
                TextColumn::make('scans')->label('QR Taraması')->sortable(),
                TextColumn::make('avg_seconds')->label('Ort. Oturum Süresi (sn)')->sortable(),
                TextColumn::make('scans_per_day')->label('Tahmini Devir Hızı (gün başına)')->sortable(),
            ])
            ->paginated([10, 25, 50])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([BulkActionGroup::make([])]);
    }
}
