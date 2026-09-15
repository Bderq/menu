<?php

namespace App\Filament\Widgets;

use App\Models\Campaign;
use App\Support\AnalyticsRange;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;

class CampaignFunnelTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $range = AnalyticsRange::fromFilters($this->pageFilters);

        return $table
            ->heading('Kampanya Hunisi · '.$range->label())
            ->query(
                Campaign::query()
                    ->fromSub(function ($query) use ($range) {
                        $query->from('campaigns')
                            ->leftJoinSub(
                                DB::table('interactions')
                                    ->join('visits', 'interactions.visit_id', '=', 'visits.id')
                                    ->where('interactions.interactable_type', Campaign::class)
                                    ->whereIn('interactions.type', ['campaign_impression', 'click'])
                                    ->whereBetween('interactions.created_at', [$range->from, $range->to])
                                    ->when($range->storeId, fn ($q) => $q->where('visits.store_id', $range->storeId))
                                    ->selectRaw('interactions.interactable_id as campaign_id')
                                    ->selectRaw("count(*) filter (where interactions.type = 'campaign_impression') as impressions")
                                    ->selectRaw("count(*) filter (where interactions.type = 'click') as clicks")
                                    ->groupBy('interactions.interactable_id'),
                                'stats',
                                'stats.campaign_id',
                                '=',
                                'campaigns.id'
                            )
                            ->select([
                                'campaigns.id',
                                'campaigns.name',
                                'campaigns.start_date',
                                'campaigns.end_date',
                                DB::raw('coalesce(stats.impressions, 0) as impressions'),
                                DB::raw('coalesce(stats.clicks, 0) as clicks'),
                            ])
                            // Only campaigns with at least one funnel event in range are worth listing.
                            ->whereNotNull('stats.campaign_id');
                    }, 'campaigns')
            )
            ->defaultSort('impressions', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Kampanya'),
                TextColumn::make('impressions')
                    ->label('Gösterim')
                    ->sortable(),
                TextColumn::make('clicks')
                    ->label('Tıklama')
                    ->sortable(),
                TextColumn::make('ctr')
                    ->label('CTR')
                    ->state(fn ($record) => $record->impressions > 0
                        ? round($record->clicks / $record->impressions * 100, 1).'%'
                        : '—')
                    ->badge()
                    ->color(fn ($record) => $record->impressions > 0 && ($record->clicks / $record->impressions) >= 0.1 ? 'success' : 'gray'),
                TextColumn::make('impressions_per_day')
                    ->label('Gösterim / Gün (aktif)')
                    ->state(function ($record) use ($range) {
                        // "is_live süresiyle normalize": impressions divided by the number
                        // of days the campaign was actually live inside the selected range,
                        // so a campaign only active for part of the window isn't penalized
                        // next to one that ran the whole time.
                        $start = $record->start_date ? \Carbon\CarbonImmutable::parse($record->start_date) : $range->from;
                        $end = $record->end_date ? \Carbon\CarbonImmutable::parse($record->end_date) : $range->to;
                        $liveFrom = $start->max($range->from);
                        $liveTo = $end->min($range->to);
                        $days = max(1, $liveFrom->diffInDays($liveTo, true));

                        return round($record->impressions / $days, 1);
                    }),
            ])
            ->paginated([5, 10, 25])
            ->headerActions([
                //
            ])
            ->recordActions([
                //
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    //
                ]),
            ]);
    }
}
