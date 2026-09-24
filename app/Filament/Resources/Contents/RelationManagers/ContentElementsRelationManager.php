<?php

namespace App\Filament\Resources\Contents\RelationManagers;

use App\Support\ContentElementType;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class ContentElementsRelationManager extends RelationManager
{
    protected static string $relationship = 'elements';

    protected static ?string $title = 'Éléments';

    protected static string | BackedEnum | null $icon = Heroicon::OutlinedSquaresPlus;

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->elements()->count();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('element_type')
                    ->label('Type d’élément')
                    ->options(ContentElementType::labels())
                    ->required()
                    ->native(false)
                    ->searchable()
                    ->rules([
                        Rule::in(ContentElementType::all()),
                    ]),
                TextInput::make('position_x')
                    ->label('Position X')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                TextInput::make('position_y')
                    ->label('Position Y')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                TextInput::make('width')
                    ->label('Largeur')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1),
                TextInput::make('height')
                    ->label('Hauteur')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1),
                TextInput::make('color')
                    ->label('Couleur')
                    ->maxLength(32)
                    ->placeholder('#FFAA00'),
                TextInput::make('sort_order')
                    ->label('Ordre')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                KeyValue::make('data')
                    ->label('Données')
                    ->keyLabel('Clé')
                    ->valueLabel('Valeur')
                    ->reorderable()
                    ->nullable()
                    ->columnSpanFull()
                    ->helperText('Paramètres spécifiques à l’élément (ex. text => 18°C).'),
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
                    ->label('Ordre')
                    ->sortable(),
                TextColumn::make('element_type')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state): string => ContentElementType::label($state))
                    ->badge(),
                TextColumn::make('position_x')
                    ->label('X')
                    ->sortable(),
                TextColumn::make('position_y')
                    ->label('Y')
                    ->sortable(),
                TextColumn::make('width')
                    ->label('L')
                    ->sortable(),
                TextColumn::make('height')
                    ->label('H')
                    ->sortable(),
                TextColumn::make('color')
                    ->label('Couleur')
                    ->placeholder('—'),
                TextColumn::make('data')
                    ->label('Données')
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
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ])
            ->emptyStateHeading('Aucun élément')
            ->emptyStateDescription('Ajoutez les objets graphiques qui composent ce contenu.');
    }
}
