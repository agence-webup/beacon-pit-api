<?php

namespace App\Filament\Resources\Displays\Schemas;

use App\Models\Display;
use App\Support\Display\DisplayTransition;
use App\Support\Locale;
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
                Section::make(__('Informations générales'))
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('Nom')),
                        TextEntry::make('identifier')
                            ->label(__('Identifiant'))
                            ->copyable(),
                        TextEntry::make('locale')
                            ->label(__('Langue des textes du panneau'))
                            ->state(fn (Display $record): string => Locale::labels()[$record->effectiveLocale()]),
                        IconEntry::make('enabled')
                            ->label(__('Statut'))
                            ->boolean()
                            ->trueIcon('heroicon-o-check-circle')
                            ->falseIcon('heroicon-o-x-circle')
                            ->trueColor('success')
                            ->falseColor('danger'),
                    ]),
                Section::make(__('Matériel'))
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->columns(2)
                    ->schema([
                        TextEntry::make('dimensions')
                            ->label(__('Dimensions'))
                            ->state(fn (Display $record): string => $record->formattedDimensions()),
                        TextEntry::make('width')
                            ->label(__('Largeur'))
                            ->suffix(' px'),
                        TextEntry::make('height')
                            ->label(__('Hauteur'))
                            ->suffix(' px'),
                    ]),
                Section::make(__('Luminosité'))
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->columns(3)
                    ->schema([
                        TextEntry::make('brightness')
                            ->label(__('Luminosité'))
                            ->suffix(' %'),
                        TextEntry::make('night_window')
                            ->label(__('Mode nuit'))
                            ->state(fn (Display $record): string => $record->nightModeLabel()),
                        TextEntry::make('effective_brightness')
                            ->label(__('Luminosité actuelle'))
                            ->state(fn (Display $record): string => $record->effectiveBrightness() === 0 ? __('Éteint') : $record->effectiveBrightness().' %'),
                    ]),
                Section::make(__('Transition par défaut'))
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        TextEntry::make('default_transition')
                            ->hiddenLabel()
                            ->state(function (Display $record): string {
                                $transition = DisplayTransition::defaultFor($record);

                                if ($transition === null) {
                                    return __('Aucune : l’affichage change d’un coup.');
                                }

                                $label = $transition['type'] === 'fade'
                                    ? __('Fondu de :duration ms', ['duration' => $transition['duration_ms']])
                                    : __('Glissement vers :direction de :duration ms', ['direction' => mb_strtolower(PlaylistDirection::label($transition['direction'])), 'duration' => $transition['duration_ms']]);

                                return $record->transition_type === null ? __(':transition (réglage système)', ['transition' => $label]) : $label;
                            }),
                    ]),
                Section::make('Raspberry')
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->description(__('Ce que le Raspberry annonce de lui-même, chaque minute.'))
                    ->schema([
                        TextEntry::make('client_version')
                            ->label(__('Version du logiciel'))
                            ->placeholder(__('Inconnue (jamais reçue)')),
                        TextEntry::make('node_version')
                            ->label('Node.js')
                            ->state(fn (Display $record): ?string => $record->client_status['node_version'] ?? null)
                            ->placeholder('—'),
                        TextEntry::make('led_enabled')
                            ->label(__('Matériel LED'))
                            ->state(fn (Display $record): ?string => match ($record->client_status['led_enabled'] ?? null) {
                                true => __('Actif'),
                                false => __('Désactivé (mode logiciel)'),
                                default => null,
                            })
                            ->placeholder('—'),
                        TextEntry::make('reported_brightness')
                            ->label(__('Luminosité réelle'))
                            ->state(fn (Display $record): ?string => isset($record->client_status['brightness']) ? $record->client_status['brightness'].' %' : null)
                            ->placeholder('—'),
                        TextEntry::make('started_at')
                            ->label(__('Démarré'))
                            ->state(fn (Display $record): ?string => ($record->client_status['started_at'] ?? null) === null
                                ? null
                                : Carbon::parse($record->client_status['started_at'])->diffForHumans())
                            ->placeholder('—'),
                        TextEntry::make('client_status_at')
                            ->label(__('Dernier rapport'))
                            ->state(fn (Display $record): string => $record->client_status_at === null
                                ? __('Aucun')
                                : ($record->hasRecentClientStatus() ? $record->client_status_at->diffForHumans() : __(':time (ancien : le panneau est probablement hors ligne)', ['time' => $record->client_status_at->diffForHumans()]))),
                        TextEntry::make('client_last_error')
                            ->label(__('Dernière erreur'))
                            ->state(fn (Display $record): string => ($error = $record->clientLastError()) === null
                                ? __('Aucune')
                                : __(':message (:date)', ['message' => $error['message'], 'date' => Carbon::parse($error['at'])->timezone(config('app.display_timezone'))->format(Locale::localizeDate('d/m/Y H:i:s'))]))
                            ->color(fn (Display $record): string => $record->clientLastError() === null ? 'success' : 'danger'),
                    ])
                    ->columns(2),
                Section::make(__('Connexion'))
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        TextEntry::make('websocket_token')
                            ->label(__('Clé du Raspberry'))
                            ->state(fn (Display $record): string => $record->maskedToken() ?? (filled($record->token_hash) ? __('Configuré') : __('Aucune clé'))),
                        TextEntry::make('last_seen_at')
                            ->label(__('Dernière activité'))
                            ->state(fn (Display $record): string => $record->lastSeenLabel()),
                    ]),
            ]);
    }
}
