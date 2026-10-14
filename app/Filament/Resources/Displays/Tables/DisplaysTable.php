<?php

namespace App\Filament\Resources\Displays\Tables;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Displays\DisplayResource;
use App\Models\Display;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DisplaysTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->state(fn (Display $record): string => $record->statusLabel())
                    ->color(fn (Display $record): string => $record->statusColor()),
                TextColumn::make('identifier')->visibleFrom('sm')
                    ->label('Identifiant')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('dimensions')->visibleFrom('sm')
                    ->label('Dimensions')
                    ->state(fn (Display $record): string => $record->formattedDimensions())
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('width', $direction)->orderBy('height', $direction)),
                TextColumn::make('token_prefix')
                    ->label('Clé')
                    ->state(fn (Display $record): string => $record->maskedToken() ?? '—')
                    ->fontFamily('mono')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('token_expires_at')
                    ->label('Expiration de la clé')
                    ->state(fn (Display $record): string => $record->token_expires_at?->timezone(config('app.display_timezone'))->format('d/m/Y') ?? 'Jamais')
                    ->badge()
                    ->color(fn (Display $record): string => $record->tokenHasExpired() ? 'danger' : 'gray')
                    ->tooltip(fn (Display $record): ?string => $record->tokenHasExpired() ? 'Clé expirée : le Raspberry est refusé. Régénérez-la.' : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_seen_at')->visibleFrom('sm')
                    ->label('Dernière activité')
                    ->formatStateUsing(fn (?string $state, Display $record): string => $record->lastSeenLabel())
                    ->sortable(),
            ])
            ->emptyStateHeading('Aucun panneau')
            ->emptyStateDescription('Créez un panneau, puis copiez sa clé sur le Raspberry pour qu’il se connecte.')
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options([
                        'online' => 'En ligne',
                        'offline' => 'Hors ligne',
                        'disabled' => 'Désactivé',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'online' => $query->online(),
                        'offline' => $query->where('enabled', true)->where(fn (Builder $query): Builder => $query
                            ->whereNull('last_seen_at')
                            ->orWhere('last_seen_at', '<', Display::onlineThreshold())),
                        'disabled' => $query->where('enabled', false),
                        default => $query,
                    }),
            ])
            ->recordUrl(fn (Display $record): string => DisplayResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                BroadcastActions::showOnDisplay()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Diffuser un contenu'),
                BroadcastActions::playPlaylistOnDisplay()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Diffuser une playlist'),
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Modifier'),
            ]);
    }
}
