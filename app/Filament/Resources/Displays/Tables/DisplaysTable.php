<?php

namespace App\Filament\Resources\Displays\Tables;

use App\Models\Display;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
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
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
