<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Accueil de l’administration LED Panel.
 *
 * Widgets métier à ajouter lorsque les données existeront, par exemple :
 * état des displays, dernières connexions, affichage actuel, alertes actives,
 * derniers événements, activité récente.
 */
class Dashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Tableau de bord';

    protected static ?string $title = 'Administration LED Panel';

    public function getSubheading(): string | Htmlable | null
    {
        return 'Gestion et supervision du panneau LED';
    }
}
