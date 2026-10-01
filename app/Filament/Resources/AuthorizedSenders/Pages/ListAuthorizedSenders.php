<?php

namespace App\Filament\Resources\AuthorizedSenders\Pages;

use App\Filament\Resources\AuthorizedSenders\AuthorizedSenderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAuthorizedSenders extends ListRecords
{
    protected static string $resource = AuthorizedSenderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
