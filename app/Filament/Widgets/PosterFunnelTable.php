<?php

namespace App\Filament\Widgets;

use App\Models\Poster;
use App\Support\AnalyticsRange;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;

class PosterFunnelTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = 'full';

    private const MAX_SLIDES = 6;

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        return $table
            ->heading('Poster Hunisi · '.$range->label())
            ->description('Yüzdeler poster görüntüleyen kişi (oturum) sayısına göredir.')
            ->query(
                Poster::query()
                    ->fromSub(function ($query) use ($range) {
                        $stats = DB::table('interactions')
                            ->join('visits', 'interactions.visit_id', '=', 'visits.id')
                            ->where('interactions.interactable_type', Poster::class)
                            ->whereIn('interactions.type', ['poster_view', 'poster_slide', 'poster_close'])
                            ->whereBetween('interactions.created_at', [$range->from, $range->to])
                            ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
                            ->selectRaw('interactions.interactable_id as poster_id')
                            ->selectRaw("count(distinct interactions.visit_id) filter (where interactions.type = 'poster_view') as views")
                            ->selectRaw("count(distinct interactions.visit_id) filter (where interactions.type = 'poster_close' and interactions.meta->>'via' = 'end') as ended")
                            ->selectRaw("count(distinct interactions.visit_id) filter (where interactions.type = 'poster_close' and interactions.meta->>'via' = 'x') as dismissed")
                            ->selectRaw("count(distinct interactions.visit_id) filter (where interactions.type = 'poster_close' and interactions.meta->>'via' = 'cta') as clicked");

                        // meta is a plain json column: ->> yields text, so compare as text.
                        for ($i = 0; $i < self::MAX_SLIDES; $i++) {
                            $stats->selectRaw("count(distinct interactions.visit_id) filter (where interactions.type = 'poster_slide' and interactions.meta->>'index' = '{$i}') as s{$i}");
                        }

                        $stats->groupBy('interactions.interactable_id');

                        $query->from('posters')
                            ->joinSub($stats, 'stats', 'stats.poster_id', '=', 'posters.id')
                            ->select([
                                'posters.id',
                                'posters.title',
                                'posters.type',
                                DB::raw('(select count(*) from poster_slides where poster_slides.poster_id = posters.id) as slide_total'),
                                'stats.views', 'stats.ended', 'stats.dismissed', 'stats.clicked',
                                ...array_map(fn ($i) => "stats.s{$i}", range(0, self::MAX_SLIDES - 1)),
                            ]);
                    }, 'posters')
            )
            ->defaultSort('views', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('Poster')
                    ->description(fn ($record) => match ($record->type) {
                        Poster::TYPE_STORY => 'Story',
                        Poster::TYPE_SNAPSHOT => 'Şipşak yığın',
                        Poster::TYPE_PHOTO => 'Fotoğraf',
                        default => 'Karşılama',
                    }),
                TextColumn::make('views')
                    ->label('Görüntüleyen')
                    ->sortable(),
                TextColumn::make('funnel')
                    ->label('Slayt hunisi')
                    ->wrap()
                    ->state(function ($record) {
                        $base = max((int) $record->views, (int) $record->s0);
                        $steps = [];
                        for ($i = 0; $i < min((int) $record->slide_total, self::MAX_SLIDES); $i++) {
                            $count = (int) $record->{"s{$i}"};
                            $steps[] = ($i + 1).'. '.$count.($base > 0 ? ' ('.$this->percent($count, $base).')' : '');
                        }

                        return $steps ? implode(' → ', $steps) : '—';
                    }),
                TextColumn::make('ended')
                    ->label('Sona kadar')
                    ->state(fn ($record) => $this->percent($record->ended, $record->views))
                    ->badge()
                    ->color(fn ($record) => $record->views > 0 && $record->ended / $record->views >= 0.5 ? 'success' : 'gray'),
                TextColumn::make('dismissed')
                    ->label('✕ ile kapatan')
                    ->state(fn ($record) => $this->percent($record->dismissed, $record->views)),
                TextColumn::make('clicked')
                    ->label('Butona tıklayan')
                    ->state(fn ($record) => $this->percent($record->clicked, $record->views)),
            ])
            ->paginated([5, 10, 25])
            ->recordActions([])
            ->toolbarActions([]);
    }

    private function percent(int|string|null $part, int|string|null $whole): string
    {
        $part = (int) $part;
        $whole = (int) $whole;

        return $whole > 0 ? round($part / $whole * 100, 1).'%' : '—';
    }
}
