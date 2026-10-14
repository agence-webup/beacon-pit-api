<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Models\Order;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('ordered_at')
                    ->label('Passée le')
                    ->dateTime('d/m/Y H:i', config('app.display_timezone'))
                    ->sortable(),
                TextColumn::make('sender.name')->visibleFrom('sm')
                    ->label('Origine')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('external_id')->visibleFrom('sm')
                    ->label('Référence')
                    ->searchable()
                    ->placeholder('—')
                    ->copyable(),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn (string $state, Order $record): string => number_format((float) $state, 2, ',', ' ').' '.$record->currency)
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('items_count')->visibleFrom('sm')
                    ->label('Articles')
                    ->alignEnd()
                    ->sortable(),
            ])
            ->defaultSort('ordered_at', 'desc')
            ->filters([
                SelectFilter::make('authorized_sender_id')
                    ->label('Origine')
                    ->relationship('sender', 'name'),
            ])
            ->recordUrl(null);
    }
}
