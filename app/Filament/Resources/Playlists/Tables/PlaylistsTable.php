<?php

namespace App\Filament\Resources\Playlists\Tables;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Playlists\PlaylistResource;
use App\Models\Playlist;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlaylistsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('enabled')
                    ->label('Activée')
                    ->boolean(),
                TextColumn::make('items_count')
                    ->label('Contenus')
                    ->counts('items')
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Modifiée le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([])
            ->recordUrl(fn (Playlist $record): string => PlaylistResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                BroadcastActions::playPlaylist()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Diffuser'),
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Modifier'),
            ]);
    }
}
