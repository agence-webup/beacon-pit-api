<?php

namespace App\Filament\Widgets;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayFrame;
use App\Models\DisplayStream;
use App\Models\Playlist;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Key figures of the LED panels at a glance.
 */
class PanelStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -3;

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
            $this->playlists(),
            $this->framesLastDay(),
        ];
    }

    private function onlineDisplays(): Stat
    {
        $displays = Display::query()->whereBelongsTo(auth()->user());
        $total = (clone $displays)->count();
        $online = (clone $displays)->online()->count();

        return Stat::make('Panneaux connectés', "{$online} / {$total}")
            ->description($total === 0 ? 'Aucun panneau configuré' : ($online === $total ? 'Tous en ligne' : ($total - $online).' hors ligne'))
            ->descriptionIcon($online === $total && $total > 0 ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-triangle')
            ->color($total === 0 ? 'gray' : ($online === $total ? 'success' : ($online === 0 ? 'danger' : 'warning')));
    }

    private function currentlyShown(): Stat
    {
        $streams = DisplayStream::query()
            ->whereHas('display', fn ($query) => $query->whereBelongsTo(auth()->user()))
            ->with('content', 'history')
            ->get();

        $description = match ($streams->count()) {
            0 => 'Aucun contenu diffusé',
            1 => (string) ($streams->first()->content->name ?? $streams->first()->history?->content_name ?? 'Contenu supprimé'),
            default => 'Sur '.$streams->count().' panneaux',
        };

        return Stat::make('Diffusions en cours', (string) $streams->count())
            ->description($description)
            ->descriptionIcon('heroicon-m-play-circle')
            ->color($streams->isEmpty() ? 'gray' : 'primary');
    }

    private function activeContents(): Stat
    {
        $total = Content::query()->count();
        $active = Content::query()->where('enabled', true)->count();

        return Stat::make('Contenus actifs', "{$active} / {$total}")
            ->description($total - $active === 0 ? 'Tous activés' : ($total - $active).' désactivé(s)')
            ->descriptionIcon('heroicon-m-squares-2x2');
    }

    private function playlists(): Stat
    {
        return Stat::make('Playlists', (string) Playlist::query()->count())
            ->description('Séquences de contenus')
            ->descriptionIcon('heroicon-m-queue-list');
    }

    private function framesLastDay(): Stat
    {
        $frames = DisplayFrame::query()
            ->whereIn('display_id', Display::query()->whereBelongsTo(auth()->user())->select('id'))
            ->where('created_at', '>=', now()->subDay());
        $sent = (clone $frames)->whereIn('status', [DisplayFrame::Sent, DisplayFrame::Acknowledged])->count();
        $rejected = (clone $frames)->where('status', DisplayFrame::Rejected)->count();

        return Stat::make('Trames envoyées (24 h)', number_format($sent, 0, ',', ' '))
            ->description($rejected === 0 ? 'Aucune rejetée' : "{$rejected} rejetée(s)")
            ->descriptionIcon($rejected === 0 ? 'heroicon-m-check-circle' : 'heroicon-m-x-circle')
            ->color($rejected === 0 ? 'success' : 'danger');
    }
}
