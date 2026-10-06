<?php

namespace App\Filament\Resources\AuthorizedSenders\Schemas;

use App\Filament\Actions\SenderActions;
use App\Support\SenderAbility;
use App\Support\SenderType;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class AuthorizedSenderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Émetteur')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Revendeur Paris')
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Set $set, string $operation): void {
                                if ($operation === 'create') {
                                    $set('identifier', Str::slug((string) $state));
                                }
                            }),
                        TextInput::make('identifier')
                            ->label('Identifiant')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText('Identifiant technique unique (slug).'),
                        Select::make('type')
                            ->label('Type')
                            ->options(SenderType::labels())
                            ->default(SenderType::Other)
                            ->required()
                            ->native(false),
                        Toggle::make('enabled')
                            ->label('Activé')
                            ->helperText('Désactivé : refusé (401), clé conservée.')
                            ->default(true),
                    ])
                    ->columns(2),
                Section::make('Clé d’accès')
                    ->schema([
                        TextInput::make('token_prefix')
                            ->label('Clé actuelle')
                            ->disabled()
                            ->dehydrated(false)
                            ->formatStateUsing(fn ($record): string => $record?->maskedToken() ?? 'Aucune clé')
                            ->helperText('Seul le début est conservé, pour reconnaître la clé.'),
                        Actions::make([SenderActions::regenerateTokenInForm()])->key('token_actions'),
                    ])
                    ->visibleOn('edit'),
                Section::make('Autorisations')
                    ->description('Les endpoints que cet émetteur peut appeler (sinon : 403).')
                    ->schema([
                        CheckboxList::make('abilities')
                            ->label('Peut envoyer')
                            ->options(SenderAbility::labels())
                            ->required()
                            ->minItems(1)
                            ->columns(2),
                    ]),
            ]);
    }
}
