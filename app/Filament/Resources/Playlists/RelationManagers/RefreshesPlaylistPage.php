<?php

namespace App\Filament\Resources\Playlists\RelationManagers;

trait RefreshesPlaylistPage
{
    public function refreshPlaylistPage(): void
    {
        $this->dispatch('refresh-playlist-counters');
    }
}
