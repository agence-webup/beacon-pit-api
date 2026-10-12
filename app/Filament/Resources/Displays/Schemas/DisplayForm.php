<?php

namespace App\Filament\Resources\Displays\Schemas;

use App\Filament\Actions\DisplayActions;
use App\Support\PlaylistDirection;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class DisplayForm
{
    /**
     * Common HUB75 matrices and chains of them, "{width}x{height}" => label.
     *
     * @var array<string, string>
     */
    public const Formats = [
        '32x16' => '32 × 16',
        '32x32' => '32 × 32',
        '64x32' => '64 × 32 (le plus courant)',
        '64x64' => '64 × 64',
        '128x32' => '128 × 32 (deux 64 × 32 côte à côte)',
        '128x64' => '128 × 64',
    ];

    public const CustomFormat = 'custom';

    /** The largest side the composition editor draws on. */
    public const MaxSide = 256;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations générales')
                    ->extraAttributes(['class' => 'stretch-section'])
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
                    ->extraAttributes(['class' => 'stretch-section'])
                    ->schema([
                        // Not stored: it only fills the width and height, which stay the source of truth.
                        Select::make('format')
                            ->label('Format')
                            ->options(self::Formats + [self::CustomFormat => 'Autre format'])
                            ->default('64x32')
                            ->selectablePlaceholder(false)
                            ->native(false)
                            ->live()
                            ->dehydrated(false)
                            ->helperText('Des panneaux chaînés s’additionnent : deux 64 × 32 côte à côte font 128 × 32.')
                            ->afterStateHydrated(function (Select $component, Get $get): void {
                                if (blank($get('width')) || blank($get('height'))) {
                                    return;
                                }

                                $key = $get('width').'x'.$get('height');
                                $component->state(array_key_exists($key, self::Formats) ? $key : self::CustomFormat);
                            })
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if ($state === null || ! array_key_exists($state, self::Formats)) {
                                    return;
                                }

                                [$width, $height] = array_map(intval(...), explode('x', $state));
                                $set('width', $width);
                                $set('height', $height);
                            })
                            ->columnSpanFull(),
                        TextInput::make('width')
                            ->label('Largeur')
                            ->required()
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(self::MaxSide)
                            ->suffix('px')
                            ->readOnly(fn (Get $get): bool => $get('format') !== self::CustomFormat)
                            ->default(64),
                        TextInput::make('height')
                            ->label('Hauteur')
                            ->required()
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(self::MaxSide)
                            ->suffix('px')
                            ->readOnly(fn (Get $get): bool => $get('format') !== self::CustomFormat)
                            ->default(32),
                        Toggle::make('enabled')
                            ->label('Activé')
                            ->default(true)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->extraAttributes(['class' => 'stretch-section']),
                Section::make('Luminosité')
                    ->schema([
                        TextInput::make('brightness')
                            ->label('Luminosité')
                            ->required()
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->suffix('%')
                            ->default(100),
                        Toggle::make('night_mode_enabled')
                            ->label('Mode nuit')
                            ->helperText(fn (): string => 'Baisse ou éteint le panneau la nuit (heures du fuseau '.config('app.display_timezone').').')
                            ->live()
                            ->default(false)
                            ->columnSpanFull(),
                        TimePicker::make('night_starts_at')
                            ->label('Début de la nuit')
                            ->seconds(false)
                            ->format('H:i')
                            // The window is stored as typed: it is read in the display timezone, not converted.
                            ->timezone(config('app.timezone'))
                            ->required(fn (Get $get): bool => (bool) $get('night_mode_enabled'))
                            ->visible(fn (Get $get): bool => (bool) $get('night_mode_enabled')),
                        TimePicker::make('night_ends_at')
                            ->label('Fin de la nuit')
                            ->seconds(false)
                            ->format('H:i')
                            // The window is stored as typed: it is read in the display timezone, not converted.
                            ->timezone(config('app.timezone'))
                            ->required(fn (Get $get): bool => (bool) $get('night_mode_enabled'))
                            ->different('night_starts_at')
                            ->visible(fn (Get $get): bool => (bool) $get('night_mode_enabled')),
                        TextInput::make('night_brightness')
                            ->label('Luminosité la nuit')
                            ->helperText('0 % éteint complètement le panneau.')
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
                Section::make('Transition par défaut')
                    ->description('Jouée quand l’affichage fixe du panneau change. Les alertes apparaissent toujours d’un coup.')
                    ->schema([
                        Select::make('transition_type')
                            ->label('Transition')
                            ->options([
                                'fade' => 'Fondu',
                                'slide' => 'Glissement',
                                'none' => 'Aucune (changement d’un coup)',
                            ])
                            ->placeholder('Réglage système')
                            ->native(false)
                            ->live()
                            ->columnSpanFull(),
                        Select::make('transition_direction')
                            ->label('Direction')
                            ->options(PlaylistDirection::labels())
                            ->placeholder('Réglage système')
                            ->native(false)
                            ->visible(fn (Get $get): bool => $get('transition_type') === 'slide'),
                        TextInput::make('transition_duration_ms')
                            ->label('Durée')
                            ->numeric()
                            ->integer()
                            ->minValue(100)
                            ->maxValue(3000)
                            ->suffix('ms')
                            ->placeholder('Réglage système')
                            ->visible(fn (Get $get): bool => in_array($get('transition_type'), ['fade', 'slide'], true)),
                    ])
                    ->columns(2)
                    ->extraAttributes(['class' => 'stretch-section']),
                Section::make('Connexion')
                    ->columnSpanFull()
                    ->schema([
                        Placeholder::make('websocket_token_notice')
                            ->hiddenLabel()
                            ->content('La clé du Raspberry sera générée avec le panneau et affichée une seule fois.')
                            ->visibleOn('create'),
                        TextInput::make('token_prefix')
                            ->label('Clé actuelle')
                            ->disabled()
                            ->dehydrated(false)
                            ->formatStateUsing(fn ($record): string => $record?->maskedToken() ?? 'Aucune clé')
                            ->helperText('Seul le début est conservé, pour reconnaître la clé. La clé complète n’est affichée qu’à sa création.')
                            ->visibleOn('edit'),
                        DateTimePicker::make('token_expires_at')
                            ->label('La clé expire le')
                            ->timezone(config('app.display_timezone'))
                            ->native(false)
                            ->seconds(false)
                            ->placeholder('Jamais')
                            ->helperText('Passé cette date, le Raspberry est refusé tant que la clé n’est pas régénérée et copiée sur le Pi. Vide : n’expire jamais.')
                            ->visibleOn('edit'),
                        TextInput::make('last_seen_at')
                            ->label('Dernière activité')
                            ->disabled()
                            ->dehydrated(false)
                            ->formatStateUsing(fn ($record): string => $record?->lastSeenLabel() ?? 'Jamais connecté')
                            ->visibleOn('edit'),
                        Actions::make([DisplayActions::generateToken()])->key('token_actions')
                            ->visibleOn('edit'),
                    ])
                    ->columns(2),
            ]);
    }
}
