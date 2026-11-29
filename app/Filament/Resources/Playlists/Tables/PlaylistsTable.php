<?php

namespace App\Filament\Resources\Playlists\Tables;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Playlists\PlaylistResource;
use App\Models\Playlist;
use App\Support\Locale;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class PlaylistsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Nom'))
                    ->searchable()
                    ->sortable(),
                IconColumn::make('enabled')
                    ->label(__('Activée'))
                    ->boolean(),
                TextColumn::make('items_count')->visibleFrom('sm')
                    ->label(__('Contenus'))
                    ->counts('items')
                    ->sortable(),
                TextColumn::make('updated_at')->visibleFrom('sm')
                    ->label(__('Modifiée le'))
                    ->dateTime(Locale::localizeDate('d/m/Y H:i'))
                    ->sortable(),
            ])
            ->emptyStateHeading(__('Aucune playlist'))
            ->emptyStateDescription(__('Une playlist fait défiler plusieurs contenus en boucle, chacun pendant sa durée.'))
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('enabled')->label(__('Activée')),
            ])
            ->recordUrl(fn (Playlist $record): string => PlaylistResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                BroadcastActions::playPlaylist()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip(__('Diffuser')),
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip(__('Modifier')),
            ]);
    }
}
