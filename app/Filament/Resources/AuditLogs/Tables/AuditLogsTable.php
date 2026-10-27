<?php

namespace App\Filament\Resources\AuditLogs\Tables;

use App\Models\AuditLog;
use App\Support\Audit\AuditPresenter;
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

class AuditLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime(Locale::localizeDate('d/m/Y H:i:s'), config('app.display_timezone'))
                    ->sortable(),
                TextColumn::make('actor')->visibleFrom('sm')
                    ->label(__('Qui'))
                    ->searchable(),
                TextColumn::make('event')
                    ->label(__('Action'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => AuditLog::label($state))
                    ->color(fn (string $state): string => AuditLog::color($state))
                    ->sortable(),
                TextColumn::make('subject_label')->visibleFrom('sm')
                    ->label(__('Sur'))
                    ->formatStateUsing(fn (AuditLog $record): string => AuditPresenter::subject($record))
                    ->placeholder(__('—'))
                    ->searchable(),
                TextColumn::make('summary')
                    ->label(__('Détail'))
                    ->state(fn (AuditLog $record): string => self::summary($record))
                    ->wrap()
                    ->limit(120),
                TextColumn::make('ip_address')->visibleFrom('sm')
                    ->label(__('Adresse IP'))
                    ->placeholder(__('—'))
                    ->searchable()
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('event')
                    ->label(__('Action'))
                    ->options(AuditLog::labels())
                    ->multiple(),
                SelectFilter::make('subject_type')
                    ->label(__('Objet'))
                    ->options(['user' => __('Utilisateur'), 'sender' => __('Émetteur'), 'display' => __('Panneau'), 'setting' => __('Configuration')]),
                Filter::make('period')
                    ->label(__('Période'))
                    ->schema([
                        DatePicker::make('from')->label(__('Du'))->native(false),
                        DatePicker::make('until')->label(__('Au'))->native(false),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '>=', self::startOfDay($date)))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '<', self::startOfDay($date)->addDay())))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        ($data['from'] ?? null) ? __('Depuis le :date', ['date' => self::startOfDay($data['from'])->format(Locale::localizeDate('d/m/Y'))]) : null,
                        ($data['until'] ?? null) ? __('Jusqu’au :date', ['date' => self::startOfDay($data['until'])->format(Locale::localizeDate('d/m/Y'))]) : null,
                    ]))),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordActions([
                Action::make('details')
                    ->label(__('Détails'))
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (AuditLog $record): string => AuditLog::label($record->event))
                    ->modalContent(fn (AuditLog $record) => view('filament.audit.details', ['log' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Fermer')),
            ])
            ->recordUrl(null)
            ->recordAction('details')
            ->emptyStateHeading(__('Aucune entrée'))
            ->emptyStateDescription(__('Les actions d’administration apparaîtront ici.'));
    }

    /**
     * The fields that changed, under their labels, so the list stays short; the details open the before and after.
     */
    public static function summary(AuditLog $log): string
    {
        return AuditPresenter::summary($log);
    }

    private static function startOfDay(string $date): Carbon
    {
        return Carbon::parse($date, config('app.display_timezone'))->startOfDay();
    }
}
