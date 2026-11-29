<?php

namespace App\Filament\Resources\Playlists\RelationManagers;

use App\Models\PlaylistItem;
use App\Support\Display\DisplayTransition;
use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;
use App\Support\Preview\PlaylistPreview;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class PlaylistItemsRelationManager extends RelationManager
{
    use RefreshesPlaylistPage;

    protected static string $relationship = 'items';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedQueueList;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Contenus de la playlist');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->items()->count();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('content_id')
                    ->label(__('Contenu'))
                    ->relationship('content', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                // Set by dragging the rows of the table; a new item goes last.
                Hidden::make('order')
                    ->default(fn (): int => (int) $this->getOwnerRecord()->items()->max('order') + 1),
                TextInput::make('duration_seconds')
                    ->label(__('Durée (secondes)'))
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(10),
                Select::make('display_mode')
                    ->label(__('Mode d’affichage'))
                    ->options(PlaylistDisplayMode::labels())
                    ->required()
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if (! in_array($state, [PlaylistDisplayMode::Fade, PlaylistDisplayMode::Slide], true)) {
                            $set('transition_duration_ms', null);
                        }

                        if ($state !== PlaylistDisplayMode::Slide) {
                            $set('direction', null);
                        }
                    })
                    ->default(PlaylistDisplayMode::Static)
                    ->helperText(__('Transition jouée à l’entrée du contenu. Statique : le contenu apparaît d’un coup.'))
                    ->rules([
                        Rule::in(PlaylistDisplayMode::all()),
                    ]),
                Select::make('direction')
                    ->label(__('Direction'))
                    ->helperText(__('Glissement : sens du mouvement (gauche par défaut).'))
                    ->options(PlaylistDirection::labels())
                    ->nullable()
                    ->native(false)
                    ->visible(fn (Get $get): bool => $get('display_mode') === PlaylistDisplayMode::Slide)
                    ->rules([
                        Rule::in(PlaylistDirection::all()),
                    ]),
                TextInput::make('transition_duration_ms')
                    ->label(__('Durée de la transition'))
                    ->helperText(__('Entre :min et :max ms. Vide : :default ms.', ['min' => DisplayTransition::MinDurationMs, 'max' => DisplayTransition::MaxDurationMs, 'default' => DisplayTransition::ItemDurationMs]))
                    ->numeric()
                    ->integer()
                    ->minValue(DisplayTransition::MinDurationMs)
                    ->maxValue(DisplayTransition::MaxDurationMs)
                    ->suffix('ms')
                    ->placeholder((string) DisplayTransition::ItemDurationMs)
                    ->nullable()
                    ->visible(fn (Get $get): bool => in_array($get('display_mode'), [PlaylistDisplayMode::Fade, PlaylistDisplayMode::Slide], true)),
                Toggle::make('enabled')
                    ->label(__('Activé'))
                    ->default(true),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('content.name')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('content.elements'))
            ->defaultSort('order')
            ->reorderable('order')
            ->columns([
                ViewColumn::make('preview')
                    ->label(__('Aperçu'))
                    ->view('filament.playlists.frame', fn (PlaylistItem $record, PlaylistPreview $preview): array => [
                        'frame' => $preview->frame($record),
                        'scale' => 2,
                        'compact' => true,
                    ]),
                TextColumn::make('order')
                    ->label(__('Ordre'))
                    ->sortable(),
                TextColumn::make('content.name')
                    ->label(__('Contenu'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('duration_seconds')
                    ->label(__('Durée'))
                    ->suffix(' s')
                    ->sortable(),
                TextColumn::make('display_mode')
                    ->label(__('Mode'))
                    ->formatStateUsing(fn (string $state): string => PlaylistDisplayMode::label($state))
                    ->badge(),
                TextColumn::make('direction')
                    ->label(__('Direction'))
                    ->formatStateUsing(fn (?string $state): string => PlaylistDirection::label($state))
                    ->placeholder('—'),
                TextColumn::make('transition_duration_ms')
                    ->label(__('Transition'))
                    ->suffix(' ms')
                    ->placeholder('—'),
                IconColumn::make('enabled')
                    ->label(__('Activé'))
                    ->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->after(function (PlaylistItemsRelationManager $livewire): void {
                        $livewire->refreshPlaylistPage();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip(__('Modifier'))
                    ->extraModalFooterActions([
                        DeleteAction::make()
                            ->cancelParentActions()
                            ->after(function (PlaylistItemsRelationManager $livewire): void {
                                $livewire->refreshPlaylistPage();
                            }),
                    ]),
            ])
            ->emptyStateHeading(__('Aucun contenu'))
            ->emptyStateDescription(__('Ajoutez des contenus à afficher dans l’ordre souhaité.'));
    }
}
