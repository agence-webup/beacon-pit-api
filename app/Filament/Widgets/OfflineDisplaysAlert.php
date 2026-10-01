<?php

namespace App\Filament\Widgets;

use App\Models\Display;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/**
 * Banner at the top of the dashboard: all panels online, or which ones are not.
 */
class OfflineDisplaysAlert extends Widget
{
    protected static ?int $sort = -4;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '10s';

    protected string $view = 'filament.widgets.offline-displays-alert';

    /**
     * @return array{total: int, offline: Collection<int, Display>}
     */
    protected function getViewData(): array
    {
        $displays = Display::query()
            ->whereBelongsTo(auth()->user())
            ->where('enabled', true)
            ->orderBy('name')
            ->get();

        return [
            'total' => $displays->count(),
            'offline' => $displays->reject(fn (Display $display): bool => $display->isOnline())->values(),
        ];
    }
}
