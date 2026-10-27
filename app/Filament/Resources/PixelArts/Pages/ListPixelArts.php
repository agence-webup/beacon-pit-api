<?php

namespace App\Filament\Resources\PixelArts\Pages;

use App\Filament\Resources\PixelArts\PixelArtResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPixelArts extends ListRecords
{
    protected static string $resource = PixelArtResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Nouveau dessin')),
        ];
    }
}
