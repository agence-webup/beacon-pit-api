<?php

namespace App\Filament\Resources\Displays\Schemas;

use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DisplayForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations générales')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Panneau accueil'),
                        TextInput::make('identifier')
                            ->label('Identifiant')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText('Identifiant technique du Raspberry (ex. display-01).'),
                    ]),
                Section::make('Matériel')
                    ->schema([
                        TextInput::make('width')
                            ->label('Largeur')
                            ->required()
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->default(64),
                        TextInput::make('height')
                            ->label('Hauteur')
                            ->required()
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->default(32),
                        Toggle::make('enabled')
                            ->label('Activé')
                            ->default(true),
                    ])
                    ->columns(2),
                Section::make('Connexion')
                    ->schema([
                        Placeholder::make('connection_future')
                            ->hiddenLabel()
                            ->content('L’authentification du Raspberry (token) sera configurée lors de la mise en place du WebSocket.'),
                        TextInput::make('last_seen_at')
                            ->label('Dernière activité')
                            ->disabled()
                            ->dehydrated(false)
                            ->formatStateUsing(fn ($record): string => $record?->lastSeenLabel() ?? 'Jamais connecté')
                            ->visibleOn('edit'),
                    ]),
            ]);
    }
}
