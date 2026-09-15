<?php

namespace App\Filament\Concerns;

use App\Models\Store;
use App\Support\AnalyticsRange;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Shared range + store filter form for every analytics Dashboard page
 * (Analitik, Davranış). Extracted from AnalyticsDashboard so both pages read
 * the same AnalyticsRange::fromFilters($this->pageFilters) shape.
 */
trait HasAnalyticsFilters
{
    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('range')
                ->label('Aralık')
                ->options(AnalyticsRange::PRESETS)
                ->default('24h')
                ->selectablePlaceholder(false),
            DatePicker::make('from')
                ->label('Başlangıç')
                ->native(false)
                ->maxDate(now())
                ->visible(fn (Get $get): bool => $get('range') === 'custom'),
            DatePicker::make('to')
                ->label('Bitiş')
                ->native(false)
                ->maxDate(now())
                ->visible(fn (Get $get): bool => $get('range') === 'custom'),
            Select::make('store_id')
                ->label('Şube')
                ->placeholder('Tüm şubeler')
                ->options(fn () => Store::orderBy('name')->pluck('name', 'id')),
        ]);
    }
}
