<?php

namespace App\Filament\Resources\Displays\Tables;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Displays\DisplayResource;
use App\Models\Display;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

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
                TextColumn::make('identifier')
                    ->label('Identifiant')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('dimensions')
                    ->label('Dimensions')
                    ->state(fn (Display $record): string => $record->formattedDimensions())
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('width', $direction)->orderBy('height', $direction)),
                TextColumn::make('token_prefix')
                    ->label('Clé')
                    ->state(fn (Display $record): string => $record->maskedToken() ?? '—')
                    ->fontFamily('mono'),
                TextColumn::make('token_expires_at')
                    ->label('Expiration de la clé')
                    ->state(fn (Display $record): string => $record->token_expires_at?->timezone(config('app.display_timezone'))->format('d/m/Y') ?? 'Jamais')
                    ->badge()
                    ->color(fn (Display $record): string => $record->tokenHasExpired() ? 'danger' : 'gray')
                    ->tooltip(fn (Display $record): ?string => $record->tokenHasExpired() ? 'Clé expirée : le Raspberry est refusé. Régénérez-la.' : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('enabled')
                    ->label('Activé')
                    ->boolean(),
                TextColumn::make('last_seen_at')
                    ->label('Dernière activité')
                    ->formatStateUsing(fn (?string $state, Display $record): string => $record->lastSeenLabel())
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([])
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
