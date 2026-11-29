<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Contents\ContentResource;
use App\Filament\Resources\DisplayEvents\DisplayEventResource;
use App\Filament\Resources\Displays\DisplayResource;
use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Key figures of the LED panels at a glance.
 */
class PanelStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -7;

    protected ?string $pollingInterval = '10s';

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        return [
            $this->onlineDisplays(),
            $this->currentlyShown(),
            $this->activeContents(),
            $this->framesLastDay(),
        ];
    }

    private function onlineDisplays(): Stat
    {
        $displays = Display::query();
        $total = (clone $displays)->count();
        $online = (clone $displays)->online()->count();

        return Stat::make(__('Panneaux connectés'), "{$online} / {$total}")
            ->description($total === 0 ? __('Aucun panneau configuré') : ($online === $total ? __('Tous en ligne') : __(':count hors ligne', ['count' => $total - $online])))
            ->descriptionIcon($online === $total && $total > 0 ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-triangle')
            ->color($total === 0 ? 'gray' : ($online === $total ? 'success' : ($online === 0 ? 'danger' : 'warning')))
            ->url(DisplayResource::getUrl());
    }

    private function currentlyShown(): Stat
    {
        $streams = DisplayStream::query()
            ->with('content', 'history')
            ->get();

        $description = match ($streams->count()) {
            0 => __('Aucun contenu diffusé'),
            1 => (string) ($streams->first()->content->name ?? $streams->first()->history?->content_name ?? __('Contenu supprimé')),
            default => __('Sur :count panneaux', ['count' => $streams->count()]),
        };

        return Stat::make(__('Diffusions en cours'), (string) $streams->count())
            ->description($description)
            ->descriptionIcon('heroicon-m-play-circle')
            ->color($streams->isEmpty() ? 'gray' : 'primary');
    }

    private function activeContents(): Stat
    {
        $total = Content::query()->count();
        $active = Content::query()->where('enabled', true)->count();

        if ($total === 0) {
            return Stat::make(__('Contenus actifs'), '0')
                ->description(__('Aucun contenu : créez-en un pour diffuser'))
                ->descriptionIcon('heroicon-m-plus-circle')
                ->color('warning')
                ->url(ContentResource::getUrl('create'));
        }

        return Stat::make(__('Contenus actifs'), "{$active} / {$total}")
            ->description($total - $active === 0 ? __('Tous activés') : __(':count désactivé(s)', ['count' => $total - $active]))
            ->descriptionIcon('heroicon-m-squares-2x2')
            ->url(ContentResource::getUrl());
    }

    private function framesLastDay(): Stat
    {
        $frames = DisplayFrame::query()
            ->whereIn('display_id', Display::query()->select('id'))
            ->where('created_at', '>=', now()->subDay());
        $sent = (clone $frames)->whereIn('status', [DisplayFrame::Sent, DisplayFrame::Acknowledged])->count();
        $rejected = (clone $frames)->where('status', DisplayFrame::Rejected)->count();

        return Stat::make(__('Images envoyées (24 h)'), number_format($sent, 0, ',', ' '))
            ->description($rejected === 0 ? __('Aucune refusée par un panneau') : __(':count refusée(s) par un panneau', ['count' => $rejected]))
            ->descriptionIcon($rejected === 0 ? 'heroicon-m-check-circle' : 'heroicon-m-x-circle')
            ->color($rejected === 0 ? 'success' : 'danger')
            ->url(DisplayEventResource::getUrl());
    }
}
