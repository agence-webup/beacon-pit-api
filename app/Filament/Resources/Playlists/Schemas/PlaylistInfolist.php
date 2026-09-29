<?php

namespace App\Filament\Resources\Playlists\Schemas;

use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlaylistInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations générales')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nom'),
                        IconEntry::make('enabled')
                            ->label('Activée')
                            ->boolean(),
                        TextEntry::make('description')
                            ->label('Description')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make('Séquence de contenus')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->placeholder('Aucun contenu dans cette playlist.')
                            ->table([
                                TableColumn::make('Ordre'),
                                TableColumn::make('Contenu'),
                                TableColumn::make('Durée'),
                                TableColumn::make('Mode'),
                                TableColumn::make('Direction'),
                                TableColumn::make('Activé'),
                            ])
                            ->schema([
                                TextEntry::make('order')
                                    ->hiddenLabel(),
                                TextEntry::make('content.name')
                                    ->hiddenLabel(),
                                TextEntry::make('duration_seconds')
                                    ->hiddenLabel()
                                    ->suffix(' s'),
                                TextEntry::make('display_mode')
                                    ->hiddenLabel()
                                    ->formatStateUsing(fn (string $state): string => PlaylistDisplayMode::label($state)),
                                TextEntry::make('direction')
                                    ->hiddenLabel()
                                    ->formatStateUsing(fn (?string $state): string => PlaylistDirection::label($state)),
                                IconEntry::make('enabled')
                                    ->hiddenLabel()
                                    ->boolean(),
                            ]),
                    ]),
                Section::make('Dates')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Créée le')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('updated_at')
                            ->label('Modifiée le')
                            ->dateTime('d/m/Y H:i'),
                    ]),
            ]);
    }
}
