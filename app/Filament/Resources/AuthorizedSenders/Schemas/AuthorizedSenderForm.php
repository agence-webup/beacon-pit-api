<?php

namespace App\Filament\Resources\AuthorizedSenders\Schemas;

use App\Filament\Actions\SenderActions;
use App\Support\SenderAbility;
use App\Support\SenderType;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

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
                        DateTimePicker::make('token_expires_at')
                            ->label('Expire le')
                            ->timezone(config('app.display_timezone'))
                            ->native(false)
                            ->seconds(false)
                            ->placeholder('Jamais')
                            ->helperText('Passé cette date, la clé est refusée (401) jusqu’à sa régénération. Vide : n’expire jamais.'),
                        Actions::make([SenderActions::regenerateTokenInForm()])->key('token_actions'),
                    ])
                    ->visibleOn('edit'),
                Section::make('Adresses autorisées')
                    ->description('Restreint les appels de cet émetteur à ces adresses IP (ou plages CIDR). Vide : toutes les adresses sont acceptées.')
                    ->schema([
                        TagsInput::make('allowed_ips')
                            ->label('Adresses IP')
                            ->placeholder('203.0.113.7 ou 203.0.113.0/24')
                            ->nestedRecursiveRules([
                                fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                    if (! is_string($value) || ! self::isAddressOrRange($value)) {
                                        $fail("« {$value} » n’est pas une adresse IP ou une plage CIDR valide.");
                                    }
                                },
                            ]),
                    ]),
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

    public static function isAddressOrRange(string $value): bool
    {
        $address = str_contains($value, '/') ? explode('/', $value, 2)[0] : $value;
        $prefix = str_contains($value, '/') ? explode('/', $value, 2)[1] : null;

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if ($prefix === null) {
            return true;
        }

        $max = str_contains($address, ':') ? 128 : 32;

        return ctype_digit($prefix) && (int) $prefix <= $max && IpUtils::checkIp($address, $value);
    }
}
