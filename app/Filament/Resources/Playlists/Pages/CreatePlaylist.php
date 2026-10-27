<?php

namespace App\Filament\Resources\Playlists\Pages;

use App\Filament\Resources\Playlists\PlaylistResource;
use App\Models\Playlist;
use Filament\Resources\Pages\CreateRecord;

class CreatePlaylist extends CreateRecord
{
    protected static string $resource = PlaylistResource::class;

    public function mount(): void
    {
        $this->authorizeAccess();

        $playlist = Playlist::query()->create([
            'name' => __('Nouvelle playlist'),
            'enabled' => true,
        ]);

        $this->redirect(PlaylistResource::getUrl('edit', ['record' => $playlist]));
    }
}
