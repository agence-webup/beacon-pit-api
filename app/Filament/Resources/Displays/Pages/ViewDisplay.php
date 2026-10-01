<?php

namespace App\Filament\Resources\Displays\Pages;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Displays\DisplayResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewDisplay extends ViewRecord
{
    protected static string $resource = DisplayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BroadcastActions::showOnDisplay(),
            BroadcastActions::playPlaylistOnDisplay(),
            BroadcastActions::stop(),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }
}
