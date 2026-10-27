<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Alerts\AlertResource;
use App\Models\Alert;
use App\Support\AlertLevel;
use App\Support\Locale;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Alerts raised by the senders and not resolved yet, the most severe first. Hidden when there is none: the widget
 * stays on the page (and keeps polling) so that a first alert shows up without reloading the dashboard.
 */
class ActiveAlertsTable extends TableWidget
{
    protected static ?int $sort = -8;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '10s';

    protected string $view = 'filament.widgets.active-alerts';

    protected function getTableHeading(): string|Htmlable|null
    {
        return __('Alertes actives');
    }

    public function hasActiveAlerts(): bool
    {
        return Alert::query()->active()->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Alert::query()
                ->active()
                ->with('sender', 'displays:id,name')
                ->orderByRaw("case level when 'critical' then 0 when 'warning' then 1 else 2 end")
                ->latest('occurred_at'))
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5)
            ->headerActions([
                Action::make('all')
                    ->label(__('Toutes les alertes'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->url(AlertResource::getUrl()),
            ])
            ->columns([
                TextColumn::make('level')
                    ->label(__('Niveau'))
                    ->badge()
                    ->color(fn (string $state): string => AlertLevel::color($state))
                    ->formatStateUsing(fn (string $state): string => AlertLevel::labels()[$state] ?? $state),
                TextColumn::make('title')
                    ->label(__('Alerte'))
                    ->description(fn (Alert $record): ?string => $record->detail)
                    ->wrap(),
                TextColumn::make('panels')
                    ->label(__('Panneaux'))
                    ->state(fn (Alert $record): string => $record->all_displays ? __('Tous') : $record->displays->pluck('name')->join(', '))
                    ->wrap(),
                TextColumn::make('sender.name')->label(__('Origine'))->placeholder('—'),
                TextColumn::make('occurred_at')
                    ->label(__('Survenue'))
                    ->state(fn (Alert $record): string => $record->occurred_at->diffForHumans())
                    ->tooltip(fn (Alert $record): string => $record->occurred_at->timezone(config('app.display_timezone'))->format(Locale::localizeDate('d/m/Y H:i'))),
            ])
            ->recordActions([
                Action::make('resolve')
                    ->label(__('Résoudre'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->action(fn (Alert $record) => $record->resolve()),
            ]);
    }
}
