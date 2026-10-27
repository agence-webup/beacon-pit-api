<?php

namespace App\Filament\Resources\Displays\RelationManagers;

use App\Support\Locale;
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

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedQueueList;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Playlists');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->displayPlaylists()->count();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('playlist_id')
                    ->label(__('Playlist'))
                    ->relationship('playlist', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                DateTimePicker::make('starts_at')
                    ->label(__('Début'))
                    ->seconds(false)
                    ->nullable(),
                DateTimePicker::make('ends_at')
                    ->label(__('Fin'))
                    ->seconds(false)
                    ->nullable()
                    ->after('starts_at'),
                TextInput::make('priority')
                    ->label(__('Priorité'))
                    ->required()
                    ->numeric()
                    ->integer()
                    ->default(0)
                    ->helperText(__('Plus la valeur est élevée, plus la playlist est prioritaire.')),
                Toggle::make('enabled')
                    ->label(__('Activée'))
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
                    ->label(__('Playlist'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('starts_at')
                    ->label(__('Début'))
                    ->dateTime(Locale::localizeDate('d/m/Y H:i'))
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('ends_at')
                    ->label(__('Fin'))
                    ->dateTime(Locale::localizeDate('d/m/Y H:i'))
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('priority')
                    ->label(__('Priorité'))
                    ->sortable(),
                IconColumn::make('enabled')
                    ->label(__('Activée'))
                    ->boolean(),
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
            ->emptyStateHeading(__('Aucune playlist'))
            ->emptyStateDescription(__('Associez une ou plusieurs playlists à ce panneau.'));
    }
}
