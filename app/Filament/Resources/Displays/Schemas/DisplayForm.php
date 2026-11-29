<?php

namespace App\Filament\Resources\Displays\Schemas;

use App\Filament\Actions\DisplayActions;
use App\Support\Locale;
use App\Support\PlaylistDirection;
use App\Support\Preview\Panel;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class DisplayForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Informations générales'))
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Nom'))
                            ->required()
                            ->maxLength(255)
                            ->placeholder(__('Panneau accueil')),
                        TextInput::make('identifier')
                            ->label(__('Identifiant'))
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText(__('Identifiant technique du Raspberry (ex. display-01).')),
                        Select::make('locale')
                            ->label(__('Langue des textes du panneau'))
                            ->options(Locale::labels())
                            ->default(Locale::default())
                            ->required()
                            ->native(false)
                            ->helperText(__('La langue dans laquelle les textes affichés sur ce panneau sont dessinés.')),
                    ]),
                Section::make(__('Matériel'))
                    // The whole rendering (modules, previews, the frame sent) is drawn at this size.
                    ->description(__(':width × :height est le seul format géré pour l’instant : les contenus sont dessinés à cette taille.', ['width' => Panel::Width, 'height' => Panel::Height]))
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        TextInput::make('width')
                            ->label(__('Largeur'))
                            ->required()
                            ->numeric()
                            ->integer()
                            ->in([Panel::Width])
                            ->suffix('px')
                            ->readOnly()
                            ->default(Panel::Width),
                        TextInput::make('height')
                            ->label(__('Hauteur'))
                            ->required()
                            ->numeric()
                            ->integer()
                            ->in([Panel::Height])
                            ->suffix('px')
                            ->readOnly()
                            ->default(Panel::Height),
                        Toggle::make('enabled')
                            ->label(__('Activé'))
                            ->default(true)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->extraAttributes(['class' => 'stretch-section']),
                Section::make(__('Luminosité'))
                    ->schema([
                        TextInput::make('brightness')
                            ->label(__('Luminosité'))
                            ->required()
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->suffix('%')
                            ->default(100),
                        Toggle::make('night_mode_enabled')
                            ->label(__('Mode nuit'))
                            ->helperText(fn (): string => __('Baisse ou éteint le panneau la nuit (heures du fuseau :timezone).', ['timezone' => config('app.display_timezone')]))
                            ->live()
                            ->default(false)
                            ->columnSpanFull(),
                        TimePicker::make('night_starts_at')
                            ->label(__('Début de la nuit'))
                            ->seconds(false)
                            ->format('H:i')
                            // The window is stored as typed: it is read in the display timezone, not converted.
                            ->timezone(config('app.timezone'))
                            ->required(fn (Get $get): bool => (bool) $get('night_mode_enabled'))
                            ->visible(fn (Get $get): bool => (bool) $get('night_mode_enabled')),
                        TimePicker::make('night_ends_at')
                            ->label(__('Fin de la nuit'))
                            ->seconds(false)
                            ->format('H:i')
                            // The window is stored as typed: it is read in the display timezone, not converted.
                            ->timezone(config('app.timezone'))
                            ->required(fn (Get $get): bool => (bool) $get('night_mode_enabled'))
                            ->different('night_starts_at')
                            ->visible(fn (Get $get): bool => (bool) $get('night_mode_enabled')),
                        TextInput::make('night_brightness')
                            ->label(__('Luminosité la nuit'))
                            ->helperText(__('0 % éteint complètement le panneau.'))
                            ->required(fn (Get $get): bool => (bool) $get('night_mode_enabled'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%')
                            ->default(0)
                            ->visible(fn (Get $get): bool => (bool) $get('night_mode_enabled')),
                    ])
                    ->columns(2)
                    ->extraAttributes(['class' => 'stretch-section']),
                Section::make(__('Transition par défaut'))
                    ->description(__('Jouée quand l’affichage fixe du panneau change. Les alertes apparaissent toujours d’un coup.'))
                    ->schema([
                        Select::make('transition_type')
                            ->label(__('Transition'))
                            ->options([
                                'fade' => __('Fondu'),
                                'slide' => __('Glissement'),
                                'none' => __('Aucune (changement d’un coup)'),
                            ])
                            ->placeholder(__('Réglage système'))
                            ->native(false)
                            ->live()
                            ->columnSpanFull(),
                        Select::make('transition_direction')
                            ->label(__('Direction'))
                            ->options(PlaylistDirection::labels())
                            ->placeholder(__('Réglage système'))
                            ->native(false)
                            ->visible(fn (Get $get): bool => $get('transition_type') === 'slide'),
                        TextInput::make('transition_duration_ms')
                            ->label(__('Durée'))
                            ->numeric()
                            ->integer()
                            ->minValue(100)
                            ->maxValue(3000)
                            ->suffix('ms')
                            ->placeholder(__('Réglage système'))
                            ->visible(fn (Get $get): bool => in_array($get('transition_type'), ['fade', 'slide'], true)),
                    ])
                    ->columns(2)
                    ->extraAttributes(['class' => 'stretch-section']),
                Section::make(__('Connexion'))
                    ->columnSpanFull()
                    ->schema([
                        Placeholder::make('websocket_token_notice')
                            ->hiddenLabel()
                            ->content(__('La clé du Raspberry sera générée avec le panneau et affichée une seule fois.'))
                            ->visibleOn('create'),
                        TextInput::make('token_prefix')
                            ->label(__('Clé actuelle'))
                            ->disabled()
                            ->dehydrated(false)
                            ->formatStateUsing(fn ($record): string => $record?->maskedToken() ?? __('Aucune clé'))
                            ->helperText(__('Seul le début est conservé, pour reconnaître la clé. La clé complète n’est affichée qu’à sa création.'))
                            ->visibleOn('edit'),
                        DateTimePicker::make('token_expires_at')
                            ->label(__('La clé expire le'))
                            ->timezone(config('app.display_timezone'))
                            ->native(false)
                            ->seconds(false)
                            ->placeholder(__('Jamais'))
                            ->helperText(__('Passé cette date, le Raspberry est refusé tant que la clé n’est pas régénérée et copiée sur le Pi. Vide : n’expire jamais.'))
                            ->visibleOn('edit'),
                        TextInput::make('last_seen_at')
                            ->label(__('Dernière activité'))
                            ->disabled()
                            ->dehydrated(false)
                            ->formatStateUsing(fn ($record): string => $record?->lastSeenLabel() ?? __('Jamais connecté'))
                            ->visibleOn('edit'),
                        Actions::make([DisplayActions::generateToken()])->key('token_actions')
                            ->visibleOn('edit'),
                    ])
                    ->columns(2),
            ]);
    }
}
