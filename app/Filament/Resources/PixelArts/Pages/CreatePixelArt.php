<?php

namespace App\Filament\Resources\PixelArts\Pages;

use App\Filament\Resources\PixelArts\PixelArtResource;
use App\Models\PixelArt;
use Filament\Resources\Pages\CreateRecord;

class CreatePixelArt extends CreateRecord
{
    protected static string $resource = PixelArtResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['pixels'] = PixelArt::normalizeCells($data['pixels'] ?? []);
        $data['source'] = PixelArt::SourceAdmin;
        $data['user_id'] = auth()->id();

        return $data;
    }
}
