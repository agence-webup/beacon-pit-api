<?php

namespace App\Filament\Resources\Playlists\Pages;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Playlists\PlaylistResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPlaylist extends ViewRecord
{
    use RefreshesPlaylistRelationCounters;

    protected static string $resource = PlaylistResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BroadcastActions::playPlaylist(),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }
}
