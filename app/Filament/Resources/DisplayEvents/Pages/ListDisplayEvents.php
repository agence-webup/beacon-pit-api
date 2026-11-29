<?php

namespace App\Filament\Resources\DisplayEvents\Pages;

use App\Filament\Resources\DisplayEvents\DisplayEventResource;
use Filament\Resources\Pages\ListRecords;

class ListDisplayEvents extends ListRecords
{
    protected static string $resource = DisplayEventResource::class;

    public function getSubheading(): ?string
    {
        return __('Ce qui s’est passé sur les panneaux : diffusions, fins, alertes, erreurs. Pour revoir ou rejouer une image exacte, voir l’Historique.');
    }
}
