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
    protected static ?string $navigationLabel = 'Tableau de bord';

    protected static ?string $title = 'Administration Beacon Pit';

    public function getSubheading(): string|Htmlable|null
    {
        return 'Gestion et supervision du panneau LED';
    }
}
