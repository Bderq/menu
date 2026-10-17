<?php

namespace App\Filament\Resources\ReservedNicknameResource\Pages;

use App\Filament\Resources\ReservedNicknameResource;
use App\Services\Members\NicknameService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageReservedNicknames extends ManageRecords
{
    protected static string $resource = ReservedNicknameResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(function (array $data): array {
                $nicknames = app(NicknameService::class);
                $data['nickname'] = $nicknames->clean($data['nickname']);
                $data['nickname_key'] = $nicknames->key($data['nickname']);

                return $data;
            }),
        ];
    }
}
