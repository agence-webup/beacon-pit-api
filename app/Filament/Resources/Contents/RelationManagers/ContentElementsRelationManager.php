<?php

namespace App\Filament\Resources\Contents\RelationManagers;

use App\Filament\Resources\Contents\Schemas\ContentElementDataFields;
use App\Models\Content;
use App\Support\ContentElements\ContentElementRegistry;
use App\Support\ContentElementType;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class ContentElementsRelationManager extends RelationManager
{
    protected static string $relationship = 'elements';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedSquaresPlus;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Éléments');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        if (! parent::canViewForRecord($ownerRecord, $pageClass)) {
            return false;
        }

        return ! $ownerRecord instanceof Content || $ownerRecord->moduleSettings() === null;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->elements()->count();
    }

    public function form(Schema $schema): Schema
    {
        $registry = app(ContentElementRegistry::class);
        $dataFields = app(ContentElementDataFields::class);

        return $schema
            ->components([
                Select::make('element_type')
                    ->label(__('Type d’élément'))
                    ->options($registry->labels())
                    ->required()
                    ->native(false)
                    ->searchable()
                    ->live()
                    ->rules([
                        Rule::in($registry->types()),
                    ])
                    ->afterStateUpdated(function (Set $set, ?string $state) use ($registry): void {
                        if (! is_string($state) || ! $registry->has($state)) {
                            $set('data', []);

                            return;
                        }

                        $set('data', $registry->defaultDataFor($state));
                    }),
                TextInput::make('position_x')
                    ->label(__('Position X'))
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                TextInput::make('position_y')
                    ->label(__('Position Y'))
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                TextInput::make('width')
                    ->label(__('Largeur'))
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1),
                TextInput::make('height')
                    ->label(__('Hauteur'))
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1),
                TextInput::make('color')
                    ->label(__('Couleur'))
                    ->maxLength(32)
                    ->placeholder('#FFAA00'),
                TextInput::make('sort_order')
                    ->label(__('Ordre'))
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                Group::make(fn (Get $get): array => $dataFields->componentsFor(
                    is_string($get('element_type')) ? $get('element_type') : null,
                ))
                    ->columns(2)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('element_type')
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('sort_order')
                    ->label(__('Ordre'))
                    ->sortable(),
                TextColumn::make('element_type')
                    ->label(__('Type'))
                    ->formatStateUsing(fn (string $state): string => ContentElementType::label($state))
                    ->badge(),
                TextColumn::make('position_x')
                    ->label('X')
                    ->sortable(),
                TextColumn::make('position_y')
                    ->label('Y')
                    ->sortable(),
                TextColumn::make('width')
                    ->label(__('L'))
                    ->sortable(),
                TextColumn::make('height')
                    ->label(__('H'))
                    ->sortable(),
                TextColumn::make('color')
                    ->label(__('Couleur'))
                    ->placeholder('—'),
                TextColumn::make('data')
                    ->label(__('Données'))
                    ->formatStateUsing(function (mixed $state): string {
                        if (is_string($state)) {
                            $decoded = json_decode($state, true);
                            $state = is_array($decoded) ? $decoded : null;
                        }

                        if (! is_array($state) || $state === []) {
                            return '—';
                        }

                        return json_encode($state, JSON_UNESCAPED_UNICODE);
                    })
                    ->limit(40),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip(__('Modifier'))
                    ->extraModalFooterActions([
                        DeleteAction::make(),
                    ]),
            ])
            ->emptyStateHeading(__('Aucun élément'))
            ->emptyStateDescription(__('Ajoutez les objets graphiques qui composent ce contenu.'));
    }
}
