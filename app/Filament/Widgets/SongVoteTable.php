<?php

namespace App\Filament\Widgets;

use App\Models\SongVote;
use App\Support\AnalyticsRange;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;

/**
 * Şarkı oyları — aralıkta oy alan her şarkı için 👍/👎 ve net skor.
 * "Aralık" bir oyun son güncellendiği zamana göre süzülür; aynı şarkı
 * birden çok şubede oy aldıysa (şube filtresi yokken) toplanır.
 */
class SongVoteTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 22;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        $base = fn () => DB::table('song_votes')
            ->whereBetween('updated_at', [$range->from, $range->to])
            ->when($range->storeId, fn ($q) => $q->where('store_id', $range->storeId));

        $votes = $base()->count();
        $voters = $base()->distinct()->count('visitor_id');

        return $table
            ->heading('Şarkı Oyları · '.$range->label())
            ->description("{$votes} oy · {$voters} ziyaretçi")
            ->query(
                SongVote::query()->fromSub(
                    $base()
                        ->selectRaw('min(id) as id')
                        ->selectRaw('track_key')
                        ->selectRaw('max(track_name) as track_name')
                        ->selectRaw('max(artist) as artist')
                        ->selectRaw('count(*) filter (where vote = 1) as likes')
                        ->selectRaw('count(*) filter (where vote = -1) as dislikes')
                        ->selectRaw('count(*) filter (where vote = 1) - count(*) filter (where vote = -1) as score')
                        ->selectRaw('max(updated_at) as last_vote_at')
                        ->groupBy('track_key'),
                    'song_votes'
                )
            )
            ->defaultSort('score', 'desc')
            ->columns([
                TextColumn::make('track_name')
                    ->label('Şarkı')
                    ->description(fn ($record) => $record->artist),
                TextColumn::make('likes')
                    ->label('👍')
                    ->sortable(),
                TextColumn::make('dislikes')
                    ->label('👎')
                    ->sortable(),
                TextColumn::make('score')
                    ->label('Net')
                    ->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '').$state)
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'success' : ($state < 0 ? 'danger' : 'gray'))
                    ->sortable(),
                TextColumn::make('last_vote_at')
                    ->label('Son oy')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->emptyStateHeading('Bu aralıkta şarkı oyu yok')
            ->paginated([5, 10, 25]);
    }
}
