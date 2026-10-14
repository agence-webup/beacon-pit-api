<?php

namespace App\Filament\Resources\AuthorizedSenders\Tables;

use App\Filament\Actions\SenderActions;
use App\Models\AuthorizedSender;
use App\Support\SenderAbility;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AuthorizedSendersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('identifier')->visibleFrom('sm')
                    ->label('Identifiant')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('token_prefix')->visibleFrom('sm')
                    ->label('Clé')
                    ->state(fn (AuthorizedSender $record): string => $record->maskedToken() ?? '—')
                    ->fontFamily('mono'),
                TextColumn::make('token_expires_at')->visibleFrom('sm')
                    ->label('Expire')
                    ->state(fn (AuthorizedSender $record): string => $record->token_expires_at?->timezone(config('app.display_timezone'))->format('d/m/Y') ?? 'Jamais')
                    ->badge()
                    ->color(fn (AuthorizedSender $record): string => match (true) {
                        $record->tokenHasExpired() => 'danger',
                        $record->tokenExpiresSoon() => 'warning',
                        default => 'gray',
                    })
                    ->tooltip(fn (AuthorizedSender $record): ?string => $record->tokenHasExpired() ? 'Clé expirée : refusée (401). Régénérez-la.' : ($record->tokenExpiresSoon() ? 'Clé bientôt expirée : pensez à la régénérer.' : null))
                    ->sortable(),
                IconColumn::make('allowed_ips')->visibleFrom('sm')
                    ->label('IP limitées')
                    ->boolean()
                    ->state(fn (AuthorizedSender $record): bool => filled($record->allowed_ips))
                    ->tooltip(fn (AuthorizedSender $record): ?string => filled($record->allowed_ips) ? implode(', ', $record->allowed_ips) : 'Toutes les adresses'),
                TextColumn::make('type')->visibleFrom('sm')
                    ->label('Type')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state): string => AuthorizedSender::make(['type' => $state])->typeLabel()),
                TextColumn::make('abilities')->visibleFrom('sm')
                    ->label('Autorisations')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => SenderAbility::labels()[$state] ?? $state),
                IconColumn::make('enabled')
                    ->label('Activé')
                    ->boolean(),
                TextColumn::make('last_used_at')->visibleFrom('sm')
                    ->label('Dernier appel')
                    ->since()
                    ->placeholder('Jamais')
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('enabled')->label('Activé'),
            ])
            ->recordUrl(null)
            ->recordActions([
                SenderActions::regenerateToken()->iconButton()->hiddenLabel()->tooltip('Régénérer la clé'),
                EditAction::make()->iconButton()->hiddenLabel()->tooltip('Modifier'),
                DeleteAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->modalDescription('Les commandes, alertes et relevés reçus de cet émetteur seront aussi supprimés. Pour seulement le bloquer, désactivez-le.'),
            ]);
    }
}
