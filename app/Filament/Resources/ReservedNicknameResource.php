<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ReservedNicknameResource\Pages;
use App\Models\ReservedNickname;
use App\Services\Members\NicknameService;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Nicknames the staff already call regulars by, held back until the regular signs up. */
class ReservedNicknameResource extends Resource
{
    protected static ?string $model = ReservedNickname::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $navigationLabel = 'Ayrılmış Rumuzlar';

    protected static ?string $modelLabel = 'Ayrılmış Rumuz';

    protected static ?string $pluralModelLabel = 'Ayrılmış Rumuzlar';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nickname')
                ->label('Rumuz')
                ->required()
                ->maxLength(40)
                // Only on create: once handed out, the nickname lives on the member.
                ->disabledOn('edit')
                ->rules([
                    fn () => function (string $attribute, $value, Closure $fail) {
                        if ($problem = app(NicknameService::class)->problem((string) $value)) {
                            $fail($problem);
                        }
                    },
                ]),
            TextInput::make('note')
                ->label('Not')
                ->placeholder('Cuma akşamları bara oturan, Duman sever…')
                ->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nickname')->label('Rumuz')->weight('bold')->searchable(),
                TextColumn::make('note')->label('Not')->wrap()->placeholder('—'),
                TextColumn::make('member.nickname')
                    ->label('Durum')
                    ->badge()
                    ->state(fn (ReservedNickname $record) => $record->member_id ? 'Verildi' : 'Bekliyor')
                    ->color(fn (ReservedNickname $record) => $record->member_id ? 'success' : 'gray'),
                TextColumn::make('created_at')->label('Eklendi')->dateTime('d.m.Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageReservedNicknames::route('/'),
        ];
    }
}
