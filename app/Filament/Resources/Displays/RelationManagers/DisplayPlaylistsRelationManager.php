<?php

namespace App\Filament\Resources\Displays\RelationManagers;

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

class DisplayPlaylistsRelationManager extends RelationManager
{
    protected static string $relationship = 'displayPlaylists';

    protected static ?string $title = 'Playlists';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedQueueList;

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->displayPlaylists()->count();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('playlist_id')
                    ->label('Playlist')
                    ->relationship('playlist', 'name')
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
                    ->default(0)
                    ->helperText('Plus la valeur est élevée, plus la playlist est prioritaire.'),
                Toggle::make('enabled')
                    ->label('Activée')
                    ->default(true),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('playlist.name')
            ->defaultSort('priority', 'desc')
            ->columns([
                TextColumn::make('playlist.name')
                    ->label('Playlist')
                    ->searchable()
                    ->sortable(),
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
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Modifier')
                    ->extraModalFooterActions([
                        DeleteAction::make(),
                    ]),
            ])
            ->emptyStateHeading('Aucune playlist')
            ->emptyStateDescription('Associez une ou plusieurs playlists à ce display.');
    }
}
