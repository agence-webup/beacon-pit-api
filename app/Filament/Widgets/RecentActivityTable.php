<?php

namespace App\Filament\Widgets;

use App\Models\Display;
use App\Models\DisplayEvent;
use App\Support\Locale;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\Support\Htmlable;

/**
 * What changed on the panels: contents shown, ended or removed, and errors. Connections are left out
 * (the journal has them, the display status shows the current state).
 */
class RecentActivityTable extends TableWidget
{
    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '10s';

    protected function getTableHeading(): string|Htmlable|null
    {
        return __('Activité récente');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => DisplayEvent::query()
                ->whereIn('display_id', Display::query()->select('id'))
                ->whereNotIn('type', DisplayEvent::connection())
                ->with('display')
                ->latest('id'))
            ->paginated([10, 25])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading(__('Aucune activité'))
            ->emptyStateDescription(__('Les diffusions, fins de diffusion et erreurs apparaîtront ici.'))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Heure'))
                    ->dateTime(Locale::localizeDate('d/m H:i:s'), config('app.display_timezone')),
                TextColumn::make('display.name')->visibleFrom('sm')->label(__('Panneau')),
                TextColumn::make('type')
                    ->label(__('Événement'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => DisplayEvent::label($state))
                    ->color(fn (string $state): string => DisplayEvent::color($state)),
                TextColumn::make('content_name')->visibleFrom('sm')->label(__('Contenu'))->placeholder('—'),
                TextColumn::make('message')->label(__('Détail'))->placeholder('—')->wrap(),
            ]);
    }
}
