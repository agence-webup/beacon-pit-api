<?php

namespace App\Support\Filament;

use App\Providers\Filament\AdminPanelProvider;
use Filament\Support\Contracts\HasLabel;

/**
 * Groupes de navigation du panel Filament (ordre = ordre des cases).
 *
 * Enregistrés sur le panel via {@see AdminPanelProvider}
 * pour fixer l’ordre dès qu’une Resource ou Page déclare un groupe.
 * Les groupes sans entrée ne s’affichent pas dans la barre latérale.
 */
enum BeaconPitNavigationGroup: string implements HasLabel
{
    case Administration = 'Administration';
    case Donnees = 'Données';
    case Systeme = 'Système';

    public function getLabel(): string
    {
        return $this->value;
    }
}
