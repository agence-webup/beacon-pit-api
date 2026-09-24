<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationLabel = 'Tableau de bord';

    protected static ?string $title = 'Administration';

    public function getSubheading(): string | Htmlable | null
    {
        return 'Panneau LED — espace d’administration. Les ressources (displays, contenus, playlists, etc.) seront ajoutées progressivement.';
    }
}
