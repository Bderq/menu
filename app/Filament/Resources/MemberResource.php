<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MemberResource\Pages;
use App\Models\Member;
use App\Models\ReservedNickname;
use App\Services\Members\NicknameException;
use App\Services\Members\NicknameService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Members: the public nickname next to the Google name/email only admins may see.
 * Members sign themselves up from the menu, so there is no create/edit form.
 */
class MemberResource extends Resource
{
    protected static ?string $model = Member::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Üyeler';

    protected static ?string $modelLabel = 'Üye';

    protected static ?string $pluralModelLabel = 'Üyeler';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('guestMessages'))
            ->columns([
                TextColumn::make('nickname')
                    ->label('Rumuz')
                    ->placeholder('— seçmedi —')
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('name')
                    ->label('Ad')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('E-posta')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('guest_messages_count')
                    ->label('Ses Ver')
                    ->sortable(),
                TextColumn::make('banned_at')
                    ->label('Durum')
                    ->badge()
                    ->state(fn (Member $record) => $record->isBanned() ? 'Engelli' : 'Aktif')
                    ->color(fn (Member $record) => $record->isBanned() ? 'danger' : 'success'),
                TextColumn::make('created_at')
                    ->label('Katıldı')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                TextColumn::make('last_seen_at')
                    ->label('Son giriş')
                    ->since()
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('banned')
                    ->label('Durum')
                    ->placeholder('Tümü')
                    ->trueLabel('Engelli')
                    ->falseLabel('Aktif')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('banned_at'),
                        false: fn (Builder $query) => $query->whereNull('banned_at'),
                    ),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('rename')
                        ->label('Rumuzu değiştir')
                        ->icon('heroicon-o-pencil-square')
                        ->fillForm(fn (Member $record) => ['nickname' => $record->nickname])
                        ->schema([
                            TextInput::make('nickname')->label('Yeni rumuz')->required()->maxLength(40),
                        ])
                        ->action(fn (Member $record, array $data, Action $action) => self::assignNickname($record, $data['nickname'], $action)),

                    Action::make('assignReserved')
                        ->label('Ayrılmış rumuzu ver')
                        ->icon('heroicon-o-star')
                        ->modalDescription('Müdavim için ayırdığın rumuz bu üyeye geçer; eski rumuzu serbest kalır.')
                        ->schema([
                            Select::make('reserved_id')
                                ->label('Ayrılmış rumuz')
                                ->options(fn () => ReservedNickname::whereNull('member_id')->orderBy('nickname')->pluck('nickname', 'id'))
                                ->required()
                                ->searchable(),
                        ])
                        ->action(function (Member $record, array $data, Action $action) {
                            $reserved = ReservedNickname::whereNull('member_id')->findOrFail($data['reserved_id']);

                            DB::transaction(function () use ($record, $reserved, $action) {
                                $reserved->update(['member_id' => $record->id]);
                                self::assignNickname($record, $reserved->nickname, $action);
                            });
                        }),

                    Action::make('messages')
                        ->label('Ses Ver mesajları')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->url(fn (Member $record) => GuestMessageResource::getUrl('index', [
                            'filters' => ['member_id' => ['value' => $record->id]],
                        ])),

                    Action::make('ban')
                        ->label('Engelle')
                        ->icon('heroicon-o-no-symbol')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Sessiz ban: kişi fark etmez, ama mesajları Telegram\'a gitmez, beğeni ve anket oyları sayılmaz.')
                        ->hidden(fn (Member $record) => $record->isBanned())
                        ->action(fn (Member $record) => $record->update(['banned_at' => now()])),

                    Action::make('unban')
                        ->label('Engeli kaldır')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (Member $record) => $record->isBanned())
                        ->action(fn (Member $record) => $record->update(['banned_at' => null])),
                ]),
            ]);
    }

    /** Admin rename: skips the once-a-day rule, never the nickname rules. */
    private static function assignNickname(Member $member, string $nickname, Action $action): void
    {
        try {
            app(NicknameService::class)->assign($member, $nickname, force: true);
        } catch (NicknameException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $action->halt();
        }

        Notification::make()->title("Rumuz: {$member->nickname}")->success()->send();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMembers::route('/'),
        ];
    }
}
