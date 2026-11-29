<?php

namespace App\Filament\Resources\Alerts\Tables;

use App\Models\Alert;
use App\Support\AlertLevel;
use App\Support\Locale;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AlertsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('level')
                    ->label(__('Niveau'))
                    ->badge()
                    ->color(fn (string $state): string => AlertLevel::color($state))
                    ->formatStateUsing(fn (string $state): string => AlertLevel::labels()[$state] ?? $state)
                    ->sortable(),
                TextColumn::make('title')
                    ->label(__('Alerte'))
                    ->description(fn (Alert $record): ?string => $record->detail)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('displays.name')->visibleFrom('sm')
                    ->label(__('Panneaux'))
                    ->state(fn (Alert $record): string => $record->all_displays ? __('Tous') : $record->displays->pluck('name')->join(', '))
                    ->wrap(),
                TextColumn::make('sender.name')->visibleFrom('sm')
                    ->label(__('Origine'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('occurred_at')->visibleFrom('sm')
                    ->label(__('Survenue le'))
                    ->dateTime(Locale::localizeDate('d/m/Y H:i'), config('app.display_timezone'))
                    ->sortable(),
                TextColumn::make('resolved_at')->visibleFrom('sm')
                    ->label(__('Statut'))
                    ->badge()
                    ->state(fn (Alert $record): string => $record->isActive() ? __('Active') : __('Résolue'))
                    ->color(fn (string $state): string => $state === __('Active') ? 'danger' : 'success'),
            ])
            ->defaultSort('occurred_at', 'desc')
            ->filters([
                TernaryFilter::make('resolved')
                    ->label(__('Statut'))
                    ->placeholder(__('Toutes'))
                    ->trueLabel(__('Résolues'))
                    ->falseLabel(__('Actives'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('resolved_at'),
                        false: fn (Builder $query) => $query->whereNull('resolved_at'),
                        blank: fn (Builder $query) => $query,
                    )
                    ->default(false),
                SelectFilter::make('level')
                    ->label(__('Niveau'))
                    ->options(AlertLevel::labels()),
                SelectFilter::make('authorized_sender_id')
                    ->label(__('Origine'))
                    ->relationship('sender', 'name'),
            ])
            ->recordUrl(null)
            ->recordActions([
                Action::make('resolve')
                    ->label(__('Résoudre'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Alert $record): bool => $record->isActive())
                    ->requiresConfirmation()
                    ->action(fn (Alert $record) => $record->resolve()),
            ]);
    }
}
