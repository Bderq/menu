<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PosterResource\Pages;
use App\Models\Poster;
use Filament\Forms;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Carbon\Carbon;
use Illuminate\Support\Str;

class PosterResource extends Resource
{
    protected static ?string $model = Poster::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';
    protected static ?string $navigationLabel = 'Posterler';
    protected static ?string $modelLabel = 'Poster';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Poster')
                    ->schema([
                        TextInput::make('title')
                            ->label('Poster Adı')
                            ->helperText('Sadece yönetim panelinde görünür.')
                            ->required()
                            ->maxLength(80),
                        Select::make('type')
                            ->label('Gösterim Tipi')
                            ->options([
                                Poster::TYPE_WELCOME => 'Karşılama (tek tam ekran popup)',
                                Poster::TYPE_STORY => 'Story (tam ekran, otomatik ilerleyen slaytlar)',
                                Poster::TYPE_SNAPSHOT => 'Şipşak yığın (fotoğraf gibi kartlar)',
                                Poster::TYPE_PHOTO => 'Fotoğraf (sadece görsel, metinsiz)',
                            ])
                            ->default(Poster::TYPE_WELCOME)
                            ->required()
                            ->live(),
                        Select::make('frequency')
                            ->label('Gösterim Sıklığı')
                            ->options([
                                Poster::FREQUENCY_ALWAYS => 'Her girişte (varsayılan)',
                                Poster::FREQUENCY_HOURLY => 'Saatte 1',
                                Poster::FREQUENCY_DAILY => 'Günde 1',
                                Poster::FREQUENCY_WEEKLY => 'Haftada 1',
                                Poster::FREQUENCY_MONTHLY => 'Ayda 1',
                            ])
                            ->default(Poster::FREQUENCY_ALWAYS)
                            ->required()
                            ->helperText('Aynı cihazda poster en son gösterildiğinden bu yana geçen süreye göre. Poster düzenlenirse herkese yeniden gösterilir.'),
                        Select::make('color_scheme')
                            ->label('Tema Rengi')
                            ->options([
                                'dark' => 'Koyu (Açık renk yazı)',
                                'light' => 'Açık (Koyu renk yazı)',
                            ])
                            ->default('dark')
                            ->required()
                            ->visible(fn (Get $get) => $get('type') === Poster::TYPE_WELCOME),
                    ]),

                Section::make('Şubeler')
                    ->description('Bu poster hangi şubelerde gösterilsin?')
                    ->schema([
                        Select::make('stores')
                            ->label('Şubeler')
                            ->relationship('stores', 'name')
                            ->multiple()
                            ->preload()
                            ->placeholder('Tüm şubeler')
                            ->helperText('Boş bırakırsan poster tüm şubelerde gösterilir.'),
                    ]),

                Section::make('Slaytlar')
                    ->description('Karşılama tipinde tek slayt, diğer tiplerde 1–6 slayt. Fotoğraf Karşılama, Story ve Şipşak tiplerinde zorunlu değil; Fotoğraf tipinde zorunlu, metin alanları yok.')
                    ->schema([
                        Repeater::make('slides')
                            ->relationship('slides')
                            ->orderColumn('sort')
                            ->reorderable()
                            ->collapsible()
                            ->defaultItems(1)
                            ->addActionLabel('Slayt ekle')
                            ->minItems(1)
                            ->maxItems(fn (Get $get) => $get('type') === Poster::TYPE_WELCOME ? 1 : 6)
                            ->itemLabel(fn (array $state): ?string => filled($state['title'] ?? null) ? $state['title'] : 'Fotoğraf')
                            ->schema([
                                // Photo-only slides have no text, but the column is NOT NULL: fall back
                                // to the poster's admin name (also used as the image's alt text).
                                TextInput::make('title')
                                    ->label('Ana Başlık')
                                    ->required(fn (Get $get) => ! in_array($get('../../type'), [Poster::TYPE_PHOTO, Poster::TYPE_SNAPSHOT], true))
                                    ->hidden(fn (Get $get) => $get('../../type') === Poster::TYPE_PHOTO)
                                    ->dehydratedWhenHidden()
                                    // Photo slides never show the title (only used for image alt text),
                                    // so blank falls back to the admin-only poster name there. Snapshot
                                    // slides DO render this as a heading, so a blank stays blank instead
                                    // of leaking the admin-only "Poster Adı" onto the card.
                                    ->dehydrateStateUsing(fn ($state, Get $get) => filled($state)
                                        ? $state
                                        : ($get('../../type') === Poster::TYPE_PHOTO ? ($get('../../title') ?: 'Fotoğraf') : ''))
                                    ->maxLength(80),
                                TextInput::make('badge_text')
                                    ->label('Rozet Metni')
                                    ->placeholder('Örn: BUGÜNÜN ÖZEL MENÜSÜ')
                                    ->maxLength(255)
                                    ->hidden(fn (Get $get) => $get('../../type') === Poster::TYPE_PHOTO),
                                Textarea::make('body')
                                    ->label('Kısa Açıklama')
                                    ->maxLength(65535)
                                    ->hidden(fn (Get $get) => $get('../../type') === Poster::TYPE_PHOTO),
                                TextInput::make('caption')
                                    ->label('El Yazısı Not')
                                    ->helperText('Fotoğrafın altındaki not, örn: "cuma gecesi ~"')
                                    ->maxLength(60)
                                    ->visible(fn (Get $get) => $get('../../type') === Poster::TYPE_SNAPSHOT),
                                FileUpload::make('image_path')
                                    ->label(fn (Get $get) => $get('../../type') === Poster::TYPE_PHOTO ? 'Fotoğraf' : 'Fotoğraf (opsiyonel)')
                                    ->required(fn (Get $get) => $get('../../type') === Poster::TYPE_PHOTO)
                                    ->disk('public')
                                    ->directory('posters')
                                    ->image()
                                    ->maxSize(10240)
                                    ->saveUploadedFileUsing(function ($file) {
                                        return \App\Support\ImageOptimizer::store($file, 'posters', 'poster-' . Str::uuid(), targetWidth: 900, maxKb: 150);
                                    })
                                    ->helperText('Orijinal saklanır, otomatik 900px WebP\'ye (en fazla ~150 KB) optimize edilir.'),
                                Grid::make(2)
                                    ->hidden(fn (Get $get) => $get('../../type') === Poster::TYPE_PHOTO)
                                    ->schema([
                                        TextInput::make('cta_text')
                                            ->label('Buton Etiketi')
                                            ->placeholder('Örn: Menüye Git'),
                                        TextInput::make('cta_url')
                                            ->label('Buton Linki')
                                            ->placeholder('Örn: #menu'),
                                    ]),
                            ]),
                    ]),

                Section::make('Haftalık Takvim (opsiyonel)')
                    ->description('Posterin hangi gün ve saatlerde gösterileceği (Türkiye saati). Boş bırakırsan her gün, gün boyu gösterilir. Aşağıdaki başlangıç/bitiş tarihiyle birlikte çalışır.')
                    ->schema([
                        CheckboxList::make('schedule_days')
                            ->label('Günler')
                            ->options(Poster::WEEKDAYS)
                            ->columns(4)
                            ->bulkToggleable()
                            ->helperText('Hiçbiri seçili değilse her gün.'),
                        Grid::make(2)
                            ->schema([
                                TimePicker::make('schedule_from')
                                    ->label('Başlangıç saati')
                                    ->seconds(false)
                                    ->requiredWith('schedule_to'),
                                TimePicker::make('schedule_to')
                                    ->label('Bitiş saati')
                                    ->seconds(false)
                                    ->requiredWith('schedule_from')
                                    ->different('schedule_from'),
                            ]),
                        Placeholder::make('schedule_hint')
                            ->hiddenLabel()
                            ->content('Bitiş saati başlangıçtan küçükse gece yarısını geçen aralık sayılır: Cuma 22:00–02:00, cumartesi 02:00\'ye kadar sürer. Saatler boşsa gün boyu.'),
                    ]),

                Section::make('Yayın Ayarları')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                DateTimePicker::make('starts_at')
                                    ->label('Başlangıç')
                                    ->native(false)
                                    ->displayFormat('d.m.Y H:i')
                                    ->placeholder('Hemen başlar'),
                                DateTimePicker::make('ends_at')
                                    ->label('Bitiş')
                                    ->native(false)
                                    ->displayFormat('d.m.Y H:i')
                                    ->placeholder('Süresiz'),
                            ]),
                        TextInput::make('priority')
                            ->label('Öncelik')
                            ->numeric()
                            ->default(0)
                            ->helperText('Birden fazla poster aktifse yüksek öncelikli olan gösterilir.'),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('cover')
                    ->label('Görsel')
                    ->disk('public')
                    ->square()
                    ->state(fn (Poster $record) => $record->slides->first(fn ($slide) => filled($slide->image_path))?->image_path),
                TextColumn::make('title')
                    ->label('Poster')
                    ->searchable()
                    ->description(fn (Poster $record): string => (string) $record->slides->first()?->title),
                TextColumn::make('stores.name')
                    ->label('Şubeler')
                    ->badge()
                    ->placeholder('Tüm şubeler')
                    ->color('gray'),
                TextColumn::make('type')
                    ->label('Tip')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        Poster::TYPE_STORY => 'Story',
                        Poster::TYPE_SNAPSHOT => 'Şipşak yığın',
                        Poster::TYPE_PHOTO => 'Fotoğraf',
                        default => 'Karşılama',
                    })
                    ->color('info'),
                TextColumn::make('schedule')
                    ->label('Takvim')
                    ->state(fn (Poster $record): string => $record->scheduleSummary())
                    ->color('gray'),
                TextColumn::make('frequency')
                    ->label('Sıklık')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        Poster::FREQUENCY_HOURLY => 'Saatte 1',
                        Poster::FREQUENCY_DAILY => 'Günde 1',
                        Poster::FREQUENCY_WEEKLY => 'Haftada 1',
                        Poster::FREQUENCY_MONTHLY => 'Ayda 1',
                        default => 'Her girişte',
                    })
                    ->color('gray'),
                TextColumn::make('slides_count')
                    ->label('Slayt')
                    ->counts('slides')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('priority')
                    ->label('Öncelik')
                    ->sortable()
                    ->badge()
                    ->color('gray'),
                TextColumn::make('status')
                    ->label('Durum')
                    ->badge()
                    ->state(function (Poster $record): string {
                        $now = Carbon::now();
                        
                        if (!$record->is_active) {
                            return 'Pasif';
                        }
                        
                        if ($record->starts_at && $now->lt($record->starts_at)) {
                            return 'Gelecek';
                        }
                        
                        if ($record->ends_at && $now->gt($record->ends_at)) {
                            return 'Süresi Doldu';
                        }
                        
                        if (! $record->isScheduledAt()) {
                            return 'Takvim dışı';
                        }

                        return 'Aktif';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Aktif' => 'success',
                        'Gelecek' => 'info',
                        'Takvim dışı' => 'warning',
                        'Süresi Doldu' => 'danger',
                        'Pasif' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('starts_at')
                    ->label('Tarih Aralığı')
                    ->dateTime('d.m.Y H:i')
                    ->description(fn (Poster $record) => $record->ends_at ? 'Bitiş: ' . $record->ends_at->format('d.m.Y H:i') : 'Süresiz'),
                ToggleColumn::make('is_active')
                    ->label('Aktif'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('store')
                    ->label('Şube')
                    ->options(fn () => \App\Models\Store::orderBy('name')->pluck('name', 'id'))
                    ->query(fn ($query, array $data) => filled($data['value'])
                        ? $query->where(fn ($q) => $q
                            ->whereDoesntHave('stores')
                            ->orWhereHas('stores', fn ($q) => $q->whereKey($data['value'])))
                        : $query),
            ])
            ->actions([
                \Filament\Actions\EditAction::make(),
            ])
            ->bulkActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('priority', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPosters::route('/'),
            'create' => Pages\CreatePoster::route('/create'),
            'edit' => Pages\EditPoster::route('/{record}/edit'),
        ];
    }
}
