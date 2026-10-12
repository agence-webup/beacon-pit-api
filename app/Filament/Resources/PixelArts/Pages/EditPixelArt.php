<?php

namespace App\Filament\Resources\PixelArts\Pages;

use App\Filament\Resources\PixelArts\PixelArtResource;
use App\Filament\Resources\PixelArts\Tables\PixelArtsTable;
use App\Models\PixelArt;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPixelArt extends EditRecord
{
    protected static string $resource = PixelArtResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription(fn (PixelArt $record): string => PixelArtsTable::deletionWarning($record)),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['pixels'] = PixelArt::normalizeCells($data['pixels'] ?? []);

        return $data;
    }
}
