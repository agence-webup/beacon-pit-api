<?php

namespace App\Filament\Resources\DisplayEvents\Tables;

use App\Filament\Resources\DisplayHistories\DisplayHistoryResource;
use App\Models\DisplayEvent;
use App\Support\Locale;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class DisplayEventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('display'))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime(Locale::localizeDate('d/m/Y H:i:s'), config('app.display_timezone'))
                    ->sortable(),
                TextColumn::make('display.name')->visibleFrom('sm')
                    ->label(__('Panneau'))
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('Événement'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => DisplayEvent::label($state))
                    ->color(fn (string $state): string => DisplayEvent::color($state))
                    ->sortable(),
                TextColumn::make('content_name')->visibleFrom('sm')
                    ->label(__('Contenu'))
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('message')
                    ->label(__('Détail'))
                    ->placeholder('—')
                    ->wrap()
                    ->searchable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('display_id')
                    ->label(__('Panneau'))
                    ->relationship('display', 'name'),
                SelectFilter::make('type')
                    ->label(__('Événement'))
                    ->options(DisplayEvent::labels())
                    ->multiple(),
                Filter::make('period')
                    ->label(__('Période'))
                    ->schema([
                        DatePicker::make('from')->label(__('Du'))->native(false),
                        DatePicker::make('until')->label(__('Au'))->native(false),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '>=', static::startOfDay($date)))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '<', static::startOfDay($date)->addDay())))
                    ->indicateUsing(function (array $data): array {
                        return array_values(array_filter([
                            ($data['from'] ?? null) ? __('Depuis le :date', ['date' => static::startOfDay($data['from'])->format(Locale::localizeDate('d/m/Y'))]) : null,
                            ($data['until'] ?? null) ? __('Jusqu’au :date', ['date' => static::startOfDay($data['until'])->format(Locale::localizeDate('d/m/Y'))]) : null,
                        ]));
                    }),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordActions([
                Action::make('history')
                    ->label(__('Voir l’image'))
                    ->icon(Heroicon::OutlinedPhoto)
                    ->color('gray')
                    ->visible(fn (DisplayEvent $record): bool => $record->display_history_id !== null)
                    ->url(fn (DisplayEvent $record): string => DisplayHistoryResource::getUrl('index', ['tableFilters' => ['entry' => ['id' => $record->display_history_id]]])),
            ])
            ->recordUrl(null)
            ->emptyStateHeading(__('Aucun événement'))
            ->emptyStateDescription(__('Les diffusions, fins de diffusion, alertes et erreurs apparaîtront ici.'));
    }

    /**
     * Midnight of a filter date, in the display timezone (the dates shown in the table).
     */
    private static function startOfDay(string $date): Carbon
    {
        return Carbon::parse($date, config('app.display_timezone'))->startOfDay();
    }
}
