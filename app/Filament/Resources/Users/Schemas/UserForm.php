<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use App\Support\Locale;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Compte'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Nom'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label(__('Adresse e-mail'))
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Select::make('locale')
                            ->label(__('Langue'))
                            ->options(Locale::labels())
                            ->default(Locale::default())
                            ->required()
                            ->native(false),
                        TextInput::make('password')
                            ->label(__('Mot de passe'))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->rule(Password::default())
                            ->confirmed()
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): string => $operation === 'create'
                                ? __('12 caractères minimum, avec des lettres et des chiffres.')
                                : __('Laisser vide pour ne pas le changer. 12 caractères minimum, avec des lettres et des chiffres.')),
                        TextInput::make('password_confirmation')
                            ->label(__('Confirmation du mot de passe'))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation, ?string $state, Get $get): bool => $operation === 'create' || filled($get('password')))
                            ->dehydrated(false),
                    ])
                    ->columns(2),
                Section::make(__('Droits'))
                    ->description(__('Un administrateur gère les utilisateurs, les émetteurs et la configuration. Un utilisateur gère les panneaux, les contenus et les playlists (partagés par tous).'))
                    ->schema([
                        Toggle::make('is_admin')
                            ->label(__('Administrateur'))
                            ->default(false)
                            ->disabled(fn (?User $record): bool => self::isSelf($record))
                            ->helperText(fn (?User $record): ?string => self::isSelf($record) ? __('Vous ne pouvez pas modifier vos propres droits.') : null)
                            ->dehydrated(fn (?User $record): bool => ! self::isSelf($record)),
                        Toggle::make('is_active')
                            ->label(__('Compte actif'))
                            ->default(true)
                            ->disabled(fn (?User $record): bool => self::isSelf($record))
                            ->helperText(fn (?User $record): string => self::isSelf($record)
                                ? __('Vous ne pouvez pas désactiver votre propre compte.')
                                : __('Un compte désactivé ne peut plus se connecter (ses sessions s’arrêtent), sans perdre ses données.'))
                            ->dehydrated(fn (?User $record): bool => ! self::isSelf($record)),
                    ])
                    ->columns(2),
            ]);
    }

    private static function isSelf(?User $record): bool
    {
        return $record !== null && $record->is(auth()->user());
    }
}
