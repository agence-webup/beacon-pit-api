<?php

namespace App\Filament\Resources\PixelArts\Pages;

use App\Filament\Resources\PixelArts\PixelArtResource;
use App\Filament\Resources\PixelArts\Tables\PixelArtsTable;
use App\Models\PixelArt;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPixelArt extends ViewRecord
{
    protected static string $resource = PixelArtResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            PixelArtsTable::duplicateAction(),
            DeleteAction::make()
                ->modalDescription(fn (PixelArt $record): string => PixelArtsTable::deletionWarning($record)),
        ];
    }
}
