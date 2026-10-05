<?php

namespace App\Filament\Resources\Displays\Schemas;

use App\Models\Display;
use App\Support\Display\DisplayTransition;
use App\Support\PlaylistDirection;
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
                Section::make('Luminosité')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('brightness')
                            ->label('Luminosité')
                            ->suffix(' %'),
                        TextEntry::make('night_window')
                            ->label('Mode nuit')
                            ->state(fn (Display $record): string => $record->nightModeLabel()),
                        TextEntry::make('effective_brightness')
                            ->label('Luminosité actuelle')
                            ->state(fn (Display $record): string => $record->effectiveBrightness() === 0 ? 'Éteint' : $record->effectiveBrightness().' %'),
                    ]),
                Section::make('Transition par défaut')
                    ->schema([
                        TextEntry::make('default_transition')
                            ->hiddenLabel()
                            ->state(function (Display $record): string {
                                $transition = DisplayTransition::defaultFor($record);

                                if ($transition === null) {
                                    return 'Aucune : l’affichage change d’un coup.';
                                }

                                $label = $transition['type'] === 'fade' ? 'Fondu' : 'Glissement vers '.mb_strtolower(PlaylistDirection::label($transition['direction']));

                                return $label.' de '.$transition['duration_ms'].' ms'.($record->transition_type === null ? ' (réglage du système)' : '');
                            }),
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
