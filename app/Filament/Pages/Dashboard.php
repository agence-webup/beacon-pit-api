<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\PanelStatsOverview;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Accueil de l’administration Beacon Pit.
 *
 * Les tuiles de chiffres clés sont dans {@see PanelStatsOverview}.
 */
class Dashboard extends BaseDashboard
{
    public static function getNavigationLabel(): string
    {
        return __('Tableau de bord');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Tableau de bord');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('Supervision des panneaux LED');
    }
}
