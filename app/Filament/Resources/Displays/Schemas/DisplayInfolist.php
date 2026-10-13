<?php

namespace App\Filament\Resources\Displays\Schemas;

use App\Models\Display;
use App\Support\Display\DisplayTransition;
use App\Support\PlaylistDirection;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class DisplayInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations générales')
                    ->extraAttributes(['class' => 'stretch-section'])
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
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->columns(2)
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
                    ->extraAttributes(['class' => 'stretch-section'])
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
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        TextEntry::make('default_transition')
                            ->hiddenLabel()
                            ->state(function (Display $record): string {
                                $transition = DisplayTransition::defaultFor($record);

                                if ($transition === null) {
                                    return 'Aucune : l’affichage change d’un coup.';
                                }

                                $label = $transition['type'] === 'fade' ? 'Fondu' : 'Glissement vers '.mb_strtolower(PlaylistDirection::label($transition['direction']));

                                return $label.' de '.$transition['duration_ms'].' ms'.($record->transition_type === null ? ' (réglage système)' : '');
                            }),
                    ]),
                Section::make('Raspberry')
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->description('Ce que le Raspberry annonce de lui-même, chaque minute.')
                    ->schema([
                        TextEntry::make('client_version')
                            ->label('Version du logiciel')
                            ->placeholder('Inconnue (jamais reçue)'),
                        TextEntry::make('node_version')
                            ->label('Node.js')
                            ->state(fn (Display $record): ?string => $record->client_status['node_version'] ?? null)
                            ->placeholder('—'),
                        TextEntry::make('led_enabled')
                            ->label('Matériel LED')
                            ->state(fn (Display $record): ?string => match ($record->client_status['led_enabled'] ?? null) {
                                true => 'Actif',
                                false => 'Désactivé (mode logiciel)',
                                default => null,
                            })
                            ->placeholder('—'),
                        TextEntry::make('reported_brightness')
                            ->label('Luminosité réelle')
                            ->state(fn (Display $record): ?string => isset($record->client_status['brightness']) ? $record->client_status['brightness'].' %' : null)
                            ->placeholder('—'),
                        TextEntry::make('started_at')
                            ->label('Démarré')
                            ->state(fn (Display $record): ?string => ($record->client_status['started_at'] ?? null) === null
                                ? null
                                : Carbon::parse($record->client_status['started_at'])->diffForHumans())
                            ->placeholder('—'),
                        TextEntry::make('client_status_at')
                            ->label('Dernier rapport')
                            ->state(fn (Display $record): string => $record->client_status_at === null
                                ? 'Aucun'
                                : $record->client_status_at->diffForHumans().($record->hasRecentClientStatus() ? '' : ' (ancien : le panneau est probablement hors ligne)')),
                        TextEntry::make('client_last_error')
                            ->label('Dernière erreur')
                            ->state(fn (Display $record): string => ($error = $record->clientLastError()) === null
                                ? 'Aucune'
                                : $error['message'].' ('.Carbon::parse($error['at'])->timezone(config('app.display_timezone'))->format('d/m/Y H:i:s').')')
                            ->color(fn (Display $record): string => $record->clientLastError() === null ? 'success' : 'danger'),
                    ])
                    ->columns(2),
                Section::make('Connexion')
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        TextEntry::make('websocket_token')
                            ->label('Clé du Raspberry')
                            ->state(fn (Display $record): string => $record->maskedToken() ?? (filled($record->token_hash) ? 'Configuré' : 'Aucune clé')),
                        TextEntry::make('last_seen_at')
                            ->label('Dernière activité')
                            ->state(fn (Display $record): string => $record->lastSeenLabel()),
                    ]),
            ]);
    }
}
