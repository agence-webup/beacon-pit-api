<?php

namespace App\Filament\Resources\Displays\Schemas;

use App\Models\Display;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DisplayInfolist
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
                        TextEntry::make('identifier')
                            ->label('Identifiant')
                            ->copyable(),
                        IconEntry::make('enabled')
                            ->label('Statut')
                            ->boolean()
                            ->trueIcon('heroicon-o-check-circle')
                            ->falseIcon('heroicon-o-x-circle')
                            ->trueColor('success')
                            ->falseColor('danger'),
                    ]),
                Section::make('Matériel')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('dimensions')
                            ->label('Dimensions')
                            ->state(fn (Display $record): string => $record->formattedDimensions()),
                        TextEntry::make('width')
                            ->label('Largeur')
                            ->suffix(' px'),
                        TextEntry::make('height')
                            ->label('Hauteur')
                            ->suffix(' px'),
                    ]),
                Section::make('Connexion')
                    ->schema([
                        TextEntry::make('websocket_token')
                            ->label('Token Raspberry')
                            ->state(fn (Display $record): string => filled($record->token_hash) ? 'Configuré' : 'Aucun token'),
                        TextEntry::make('last_seen_at')
                            ->label('Dernière activité')
                            ->state(fn (Display $record): string => $record->lastSeenLabel()),
                    ]),
            ]);
    }
}
