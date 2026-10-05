<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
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
                Section::make('Compte')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Adresse e-mail')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('password')
                            ->label('Mot de passe')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->rule(Password::default())
                            ->confirmed()
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): string => $operation === 'create'
                                ? '12 caractères minimum, avec des lettres et des chiffres.'
                                : 'Laisser vide pour ne pas le changer. 12 caractères minimum, avec des lettres et des chiffres.'),
                        TextInput::make('password_confirmation')
                            ->label('Confirmation du mot de passe')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation, ?string $state, Get $get): bool => $operation === 'create' || filled($get('password')))
                            ->dehydrated(false),
                    ])
                    ->columns(2),
                Section::make('Droits')
                    ->description('Un administrateur gère les utilisateurs, les émetteurs et la configuration. Un utilisateur gère les displays, les contenus et les playlists (partagés par tous).')
                    ->schema([
                        Toggle::make('is_admin')
                            ->label('Administrateur')
                            ->default(false)
                            ->disabled(fn (?User $record): bool => self::isSelf($record))
                            ->helperText(fn (?User $record): ?string => self::isSelf($record) ? 'Vous ne pouvez pas modifier vos propres droits.' : null)
                            ->dehydrated(fn (?User $record): bool => ! self::isSelf($record)),
                        Toggle::make('is_active')
                            ->label('Compte actif')
                            ->default(true)
                            ->disabled(fn (?User $record): bool => self::isSelf($record))
                            ->helperText(fn (?User $record): string => self::isSelf($record)
                                ? 'Vous ne pouvez pas désactiver votre propre compte.'
                                : 'Un compte désactivé ne peut plus se connecter (ses sessions s’arrêtent), sans perdre ses données.')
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
