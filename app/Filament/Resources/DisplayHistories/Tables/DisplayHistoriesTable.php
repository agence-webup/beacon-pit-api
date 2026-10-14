<?php

namespace App\Filament\Resources\DisplayHistories\Tables;

use App\Filament\Actions\BroadcastActions;
use App\Models\DisplayHistory;
use App\Support\Preview\Panel;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DisplayHistoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['snapshot', 'display']))
            ->columns([
                ViewColumn::make('image')
                    ->label('Image')
                    ->view('filament.history.snapshot', fn (DisplayHistory $record): array => [
                        'svg' => $record->snapshot->buffer()->toSvg(Panel::Width * 2, Panel::Height * 2),
                        'width' => Panel::Width * 2,
                        'height' => Panel::Height * 2,
                    ]),
                TextColumn::make('created_at')
                    ->label('Affiché le')
                    ->dateTime('d/m/Y H:i:s', config('app.display_timezone'))
                    ->sortable(),
                TextColumn::make('display.name')->visibleFrom('sm')
                    ->label('Panneau')
                    ->sortable(),
                TextColumn::make('content_name')
                    ->label('Contenu')
                    ->description(fn (DisplayHistory $record): ?string => $record->playlist_name === null ? null : "Playlist « {$record->playlist_name} »")
                    ->placeholder('Contenu supprimé')
                    ->searchable(),
                TextColumn::make('source')->visibleFrom('sm')
                    ->label('Origine')
                    ->formatStateUsing(fn (string $state): string => DisplayHistory::sourceLabel($state))
                    ->badge(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('display_id')
                    ->label('Panneau')
                    ->relationship('display', 'name'),
                // Target of the « Voir l’image » link of the journal des diffusions.
                Filter::make('entry')
                    ->label('Entrée')
                    ->schema([TextInput::make('id')->label('Entrée n°')->numeric()])
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['id'] ?? null, fn (Builder $query, $id) => $query->whereKey($id)))
                    ->indicateUsing(fn (array $data): array => ($data['id'] ?? null) ? ['Entrée n° '.$data['id']] : []),
                SelectFilter::make('source')
                    ->label('Origine')
                    ->options(DisplayHistory::sources()),
            ])
            ->recordActions([
                BroadcastActions::replay(),
            ])
            ->recordUrl(null);
    }
}
