<?php

namespace App\Filament\Resources\Playlists\RelationManagers;

use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class DisplaysRelationManager extends RelationManager
{
    use RefreshesPlaylistPage;

    protected static string $relationship = 'displayPlaylists';

    protected static ?string $title = 'Displays';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedComputerDesktop;

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->displayPlaylists()->count();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('display_id')
                    ->label('Display')
                    ->relationship(
                        'display',
                        'name',
                        modifyQueryUsing: fn ($query) => $query->where('user_id', auth()->id()),
                    )
                    ->searchable()
                    ->preload()
                    ->required(),
                DateTimePicker::make('starts_at')
                    ->label('Début')
                    ->seconds(false)
                    ->nullable(),
                DateTimePicker::make('ends_at')
                    ->label('Fin')
                    ->seconds(false)
                    ->nullable()
                    ->after('starts_at'),
                TextInput::make('priority')
                    ->label('Priorité')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->default(0),
                Toggle::make('enabled')
                    ->label('Activée')
                    ->default(true),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('display.name')
            ->defaultSort('priority', 'desc')
            ->columns([
                TextColumn::make('display.name')
                    ->label('Display')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('display.identifier')
                    ->label('Identifiant')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('starts_at')
                    ->label('Début')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('ends_at')
                    ->label('Fin')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('priority')
                    ->label('Priorité')
                    ->sortable(),
                IconColumn::make('enabled')
                    ->label('Activée')
                    ->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->after(function (DisplaysRelationManager $livewire): void {
                        $livewire->refreshPlaylistPage();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Modifier')
                    ->extraModalFooterActions([
                        DeleteAction::make()
                            ->cancelParentActions()
                            ->after(function (DisplaysRelationManager $livewire): void {
                                $livewire->refreshPlaylistPage();
                            }),
                    ]),
            ])
            ->emptyStateHeading('Aucun display')
            ->emptyStateDescription('Ce playlist n’est associée à aucun display pour le moment.');
    }
}
